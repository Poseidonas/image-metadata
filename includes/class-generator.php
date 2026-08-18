<?php
declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

final class Generator {

	public const STATUS_META = '_icxcnika_image_status';
	public const ERROR_META  = '_icxcnika_image_error';

	public const TYPES = array( 'image/jpeg', 'image/png', 'image/webp', 'image/gif', 'image/avif' );

	public static function ready(): bool {
		if ( ! function_exists( 'wp_supports_ai' ) || ! wp_supports_ai() ) {
			return false;
		}
		try {
			return wp_ai_client_prompt( 'ping' )->isSupportedForTextGeneration();
		} catch ( \Throwable $error ) {
			unset( $error );
			return false;
		}
	}

	public static function providers(): array {
		if ( ! function_exists( 'wp_get_connectors' ) ) {
			return array();
		}

		$configured = array();

		foreach ( wp_get_connectors() as $id => $connector ) {
			if ( 'akismet' === $id ) {
				continue;
			}
			$auth    = $connector['authentication'] ?? array();
			$setting = (string) ( $auth['setting_name'] ?? '' );
			$name    = (string) ( $connector['name'] ?? $id );
			if ( '' === $setting ) {
				continue;
			}
			$configured[ (string) $id ] = array(
				'name'   => $name,
				'active' => '' !== (string) get_option( $setting, '' )
					|| ( ! empty( $auth['constant_name'] ) && defined( (string) $auth['constant_name'] ) ),
			);
		}

		return $configured;
	}

	public static function missing( array $settings, \WP_Post $attachment ): array {
		$missing = array();

		if ( $settings['do_alt'] && '' === trim( (string) get_post_meta( $attachment->ID, '_wp_attachment_image_alt', true ) ) ) {
			$missing[] = 'alt';
		}
		if ( $settings['do_caption'] && '' === trim( (string) $attachment->post_excerpt ) ) {
			$missing[] = 'caption';
		}
		if ( $settings['do_title'] && self::title_is_generated( $attachment ) ) {
			$missing[] = 'title';
		}

		return $missing;
	}

	public static function title_is_generated( \WP_Post $attachment ): bool {
		$file = get_attached_file( $attachment->ID );
		if ( ! is_string( $file ) || '' === $file ) {
			return false;
		}
		$name  = pathinfo( $file, PATHINFO_FILENAME );
		$title = trim( (string) $attachment->post_title );

		if ( '' === $title ) {
			return true;
		}

		$without_extension = (string) preg_replace( '/\.[A-Za-z0-9]{2,5}$/', '', $title );

		return $title === $name
			|| sanitize_title( $title ) === sanitize_title( $name )
			|| sanitize_title( $without_extension ) === sanitize_title( $name );
	}

	public static function run( int $attachment_id ) {
		$attachment = get_post( $attachment_id );

		if ( ! $attachment instanceof \WP_Post || 'attachment' !== $attachment->post_type ) {
			return new \WP_Error( 'icxcnika_image_not_attachment', __( 'That item is not a media file.', 'image-metadata' ) );
		}

		$mime = (string) $attachment->post_mime_type;
		if ( ! in_array( $mime, self::TYPES, true ) ) {
			self::mark( $attachment_id, 'skipped' );
			return new \WP_Error( 'icxcnika_image_unsupported', __( 'Only JPEG, PNG, WebP, GIF and AVIF images are described.', 'image-metadata' ) );
		}

		$settings = Plugin::settings();

		if ( ! self::large_enough( $attachment_id, (int) $settings['min_size'] ) ) {
			self::mark( $attachment_id, 'skipped' );
			return new \WP_Error( 'icxcnika_image_too_small', __( 'The image is smaller than the minimum size.', 'image-metadata' ) );
		}

		$fields = self::missing( $settings, $attachment );
		if ( array() === $fields ) {
			self::mark( $attachment_id, 'skipped' );
			return array();
		}

		$values = apply_filters( 'icxcnika_image_pre_generate', null, $attachment_id, $fields );

		if ( null === $values ) {
			if ( ! self::ready() ) {
				return new \WP_Error( 'icxcnika_image_no_provider', __( 'No AI provider is configured in Settings, Connectors.', 'image-metadata' ) );
			}
			$values = self::ask( $attachment_id, $mime, $fields, $settings );
		}

		if ( is_wp_error( $values ) ) {
			self::mark( $attachment_id, 'failed', $values->get_error_message() );
			return $values;
		}

		$written = self::write( $attachment, $fields, (array) $values, (int) $settings['alt_length'] );
		self::mark( $attachment_id, 'done' );
		Queue::count_usage();

		return $written;
	}

	private static function ask( int $attachment_id, string $mime, array $fields, array $settings ) {
		$path = self::path( $attachment_id );
		if ( '' === $path ) {
			return new \WP_Error( 'icxcnika_image_no_file', __( 'The image file could not be found on disk.', 'image-metadata' ) );
		}

		$builder = wp_ai_client_prompt( self::prompt( $fields, $settings ) )
			->withFile( $path, $mime )
			->usingSystemInstruction( Plugin::instruction() )
			->asJsonResponse( self::schema( $fields, (int) $settings['alt_length'] ) );

		if ( '' !== $settings['provider'] ) {
			$builder = $builder->usingProvider( (string) $settings['provider'] );
		}

		try {
			$raw = $builder->generateText();
		} catch ( \Throwable $error ) {
			return new \WP_Error( 'icxcnika_image_request_failed', $error->getMessage() );
		}

		$decoded = json_decode( (string) $raw, true );

		if ( ! is_array( $decoded ) ) {
			return new \WP_Error( 'icxcnika_image_bad_response', __( 'The provider did not return usable data.', 'image-metadata' ) );
		}

		return $decoded;
	}

	private static function prompt( array $fields, array $settings ): string {
		$wanted = array();

		if ( in_array( 'alt', $fields, true ) ) {
			$wanted[] = sprintf(
				/* translators: %d: maximum number of characters. */
				__( 'alt: alternative text of at most %d characters', 'image-metadata' ),
				(int) $settings['alt_length']
			);
		}
		if ( in_array( 'caption', $fields, true ) ) {
			$wanted[] = __( 'caption: one short sentence that can be shown under the image', 'image-metadata' );
		}
		if ( in_array( 'title', $fields, true ) ) {
			$wanted[] = __( 'title: a few words naming the subject, without punctuation at the end', 'image-metadata' );
		}

		return sprintf(
			/* translators: 1: list of requested fields, 2: language name. */
			__( 'Return %1$s. Write in %2$s.', 'image-metadata' ),
			implode( '; ', $wanted ),
			self::language()
		);
	}

	public static function language(): string {
		$locale = (string) apply_filters( 'icxcnika_image_language', get_locale() );

		if ( function_exists( '\Locale::getDisplayLanguage' ) || class_exists( '\Locale' ) ) {
			$name = \Locale::getDisplayLanguage( $locale, 'en' );
			if ( is_string( $name ) && '' !== $name ) {
				return $name;
			}
		}

		return $locale;
	}

	private static function schema( array $fields, int $alt_length ): array {
		$properties = array();

		if ( in_array( 'alt', $fields, true ) ) {
			$properties['alt'] = array(
				'type'      => 'string',
				'maxLength' => $alt_length,
			);
		}
		if ( in_array( 'caption', $fields, true ) ) {
			$properties['caption'] = array( 'type' => 'string' );
		}
		if ( in_array( 'title', $fields, true ) ) {
			$properties['title'] = array( 'type' => 'string' );
		}

		return array(
			'type'       => 'object',
			'properties' => $properties,
			'required'   => array_keys( $properties ),
		);
	}

	private static function write( \WP_Post $attachment, array $fields, array $values, int $alt_length ): array {
		$written = array();
		$post    = array();

		if ( in_array( 'alt', $fields, true ) && ! empty( $values['alt'] ) ) {
			$alt = self::clean( (string) $values['alt'] );
			if ( '' !== $alt ) {
				$alt = self::shorten( $alt, $alt_length );
				update_post_meta( $attachment->ID, '_wp_attachment_image_alt', $alt );
				$written['alt'] = $alt;
			}
		}

		if ( in_array( 'caption', $fields, true ) && ! empty( $values['caption'] ) ) {
			$caption = self::clean( (string) $values['caption'] );
			if ( '' !== $caption ) {
				$post['post_excerpt'] = $caption;
				$written['caption']   = $caption;
			}
		}

		if ( in_array( 'title', $fields, true ) && ! empty( $values['title'] ) ) {
			$title = self::clean( (string) $values['title'] );
			if ( '' !== $title ) {
				$post['post_title'] = $title;
				$written['title']   = $title;
			}
		}

		if ( array() !== $post ) {
			$post['ID'] = $attachment->ID;
			wp_update_post( $post );
		}

		return $written;
	}

	private static function clean( string $value ): string {
		$value = wp_strip_all_tags( $value );
		$value = preg_replace( '/\s+/u', ' ', $value );
		return trim( (string) $value );
	}

	private static function shorten( string $value, int $length ): string {
		if ( mb_strlen( $value ) <= $length ) {
			return $value;
		}
		return rtrim( mb_substr( $value, 0, $length ), " \t\n\r\0\x0B.,;:-" );
	}

	private static function large_enough( int $attachment_id, int $minimum ): bool {
		if ( $minimum <= 0 ) {
			return true;
		}
		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! is_array( $meta ) || empty( $meta['width'] ) || empty( $meta['height'] ) ) {
			return true;
		}
		return (int) $meta['width'] >= $minimum && (int) $meta['height'] >= $minimum;
	}

	private static function path( int $attachment_id ): string {
		$meta = wp_get_attachment_metadata( $attachment_id );
		$full = get_attached_file( $attachment_id );

		if ( is_array( $meta ) && ! empty( $meta['sizes']['medium']['file'] ) && is_string( $full ) ) {
			$candidate = dirname( $full ) . '/' . $meta['sizes']['medium']['file'];
			if ( is_readable( $candidate ) ) {
				return $candidate;
			}
		}

		return is_string( $full ) && is_readable( $full ) ? $full : '';
	}

	public static function mark( int $attachment_id, string $status, string $message = '' ): void {
		update_post_meta( $attachment_id, self::STATUS_META, $status );

		if ( '' !== $message ) {
			update_post_meta( $attachment_id, self::ERROR_META, mb_substr( $message, 0, 300 ) );
			return;
		}

		delete_post_meta( $attachment_id, self::ERROR_META );
	}
}
