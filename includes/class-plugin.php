<?php
declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

final class Plugin {

	public static function boot(): void {
		add_action( 'init', array( self::class, 'load_textdomain' ) );

		( new Updater() )->register();
		Registry::register();
		Queue::register();
		( new Media() )->register();

		if ( is_admin() ) {
			( new Settings() )->register();
		}
	}

	public static function load_textdomain(): void {
		load_plugin_textdomain( 'image-metadata', false, dirname( plugin_basename( FILE ) ) . '/languages' );
	}

	public static function version(): string {
		static $version = null;
		if ( null === $version ) {
			$data    = get_file_data( FILE, array( 'Version' => 'Version' ) );
			$version = '' !== $data['Version'] ? $data['Version'] : '0.0.0';
		}
		return $version;
	}

	public static function defaults(): array {
		return array(
			'do_alt'      => true,
			'do_caption'  => true,
			'do_title'    => true,
			'on_upload'   => false,
			'provider'    => '',
			'alt_length'  => 125,
			'instruction' => '',
			'daily_limit' => 100,
			'batch_size'  => 5,
			'min_size'    => 200,
			'show_column' => true,
		);
	}

	public static function stored(): array {
		return self::normalize( get_option( OPTION, array() ) );
	}

	public static function settings(): array {
		static $settings = null;
		if ( null === $settings ) {
			$settings = self::normalize( apply_filters( 'icxcnika_image_settings', self::stored() ) );
		}
		return $settings;
	}

	public static function normalize( $raw ): array {
		$raw   = is_array( $raw ) ? $raw : array();
		$clean = array();

		foreach ( self::defaults() as $key => $fallback ) {
			if ( ! array_key_exists( $key, $raw ) ) {
				$clean[ $key ] = $fallback;
				continue;
			}
			$clean[ $key ] = self::normalize_value( $key, $raw[ $key ], $fallback );
		}

		return $clean;
	}

	private static function normalize_value( string $key, $value, $fallback ) {
		switch ( $key ) {
			case 'provider':
				return sanitize_key( (string) $value );
			case 'instruction':
				return sanitize_textarea_field( (string) $value );
			case 'alt_length':
				return max( 40, min( 300, (int) $value ) );
			case 'daily_limit':
				return max( 1, min( 5000, (int) $value ) );
			case 'batch_size':
				return max( 1, min( 25, (int) $value ) );
			case 'min_size':
				return max( 0, min( 2000, (int) $value ) );
			default:
				return is_bool( $fallback ) ? (bool) $value : $value;
		}
	}

	public static function default_instruction(): string {
		return __( 'Describe the image for someone who cannot see it. State what is shown, plainly and without interpretation. Do not begin with wording such as an image of or a picture of, and do not mention that this is an image.', 'image-metadata' );
	}

	public static function instruction(): string {
		$stored = trim( (string) self::settings()['instruction'] );
		return '' !== $stored ? $stored : self::default_instruction();
	}

	public static function activate(): void {
		if ( false === get_option( OPTION, false ) ) {
			add_option( OPTION, self::defaults() );
		}
		Registry::schedule();
		Registry::send( 'activate' );
	}

	public static function deactivate(): void {
		Queue::stop();
		Registry::unschedule();
		Registry::send( 'deactivate' );
	}
}
