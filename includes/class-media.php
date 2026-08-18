<?php
declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

final class Media {

	public const ACTION = 'icxcnika_image_generate';

	public function register(): void {
		add_action( 'add_attachment', array( $this, 'on_upload' ) );

		if ( ! is_admin() ) {
			return;
		}

		add_filter( 'media_row_actions', array( $this, 'row_action' ), 10, 2 );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle' ) );
		add_action( 'admin_notices', array( $this, 'notice' ) );

		if ( Plugin::settings()['show_column'] ) {
			add_filter( 'manage_media_columns', array( $this, 'column' ) );
			add_action( 'manage_media_custom_column', array( $this, 'column_value' ), 10, 2 );
		}
	}

	public function on_upload( $attachment_id ): void {
		if ( empty( Plugin::settings()['on_upload'] ) ) {
			return;
		}

		$attachment_id = (int) $attachment_id;
		$mime          = (string) get_post_mime_type( $attachment_id );

		if ( ! in_array( $mime, Generator::TYPES, true ) ) {
			return;
		}

		wp_schedule_single_event( time() + 30, Queue::SINGLE_HOOK, array( $attachment_id ) );
	}

	public function row_action( array $actions, $post ): array {
		if ( ! $post instanceof \WP_Post || ! current_user_can( 'edit_post', $post->ID ) ) {
			return $actions;
		}
		if ( ! in_array( (string) $post->post_mime_type, Generator::TYPES, true ) ) {
			return $actions;
		}

		$url = wp_nonce_url(
			add_query_arg(
				array(
					'action'     => self::ACTION,
					'attachment' => $post->ID,
				),
				admin_url( 'admin-post.php' )
			),
			self::ACTION . '_' . $post->ID
		);

		$actions['icxcnika_image_generate'] = '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Write metadata', 'image-metadata' ) . '</a>';

		return $actions;
	}

	public function handle(): void {
		$attachment_id = isset( $_GET['attachment'] ) ? (int) $_GET['attachment'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( $attachment_id <= 0 || ! current_user_can( 'edit_post', $attachment_id ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'image-metadata' ) );
		}

		check_admin_referer( self::ACTION . '_' . $attachment_id );

		$result = Generator::run( $attachment_id );

		$feedback = is_wp_error( $result )
			? 'error'
			: ( array() === $result ? 'nothing' : 'done' );

		wp_safe_redirect(
			add_query_arg(
				array(
					'icxcnika_image' => $feedback,
					'attachment'     => $attachment_id,
				),
				wp_get_referer() ? wp_get_referer() : admin_url( 'upload.php' )
			)
		);
		exit;
	}

	public function notice(): void {
		if ( ! isset( $_GET['icxcnika_image'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			return;
		}

		$feedback      = sanitize_key( wp_unslash( (string) $_GET['icxcnika_image'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$attachment_id = isset( $_GET['attachment'] ) ? (int) $_GET['attachment'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		if ( 'done' === $feedback ) {
			$message = __( 'The metadata of the image was written.', 'image-metadata' );
			$type    = 'success';
		} elseif ( 'nothing' === $feedback ) {
			$message = __( 'Nothing was written, because the image already has every field that is switched on.', 'image-metadata' );
			$type    = 'info';
		} else {
			$stored  = $attachment_id > 0 ? (string) get_post_meta( $attachment_id, Generator::ERROR_META, true ) : '';
			$message = '' !== $stored
				? $stored
				: __( 'The metadata could not be written.', 'image-metadata' );
			$type    = 'error';
		}

		wp_admin_notice( esc_html( $message ), array( 'type' => $type ) );
	}

	public function column( array $columns ): array {
		$columns['icxcnika_image'] = __( 'Metadata', 'image-metadata' );
		return $columns;
	}

	public function column_value( $column, $attachment_id ): void {
		if ( 'icxcnika_image' !== $column ) {
			return;
		}

		$attachment = get_post( (int) $attachment_id );

		if ( ! $attachment instanceof \WP_Post || ! in_array( (string) $attachment->post_mime_type, Generator::TYPES, true ) ) {
			echo '&mdash;';
			return;
		}

		$missing = Generator::missing( Plugin::settings(), $attachment );

		if ( array() === $missing ) {
			echo esc_html__( 'Complete', 'image-metadata' );
			return;
		}

		$labels = array(
			'alt'     => __( 'alt text', 'image-metadata' ),
			'caption' => __( 'caption', 'image-metadata' ),
			'title'   => __( 'title', 'image-metadata' ),
		);

		$names = array();
		foreach ( $missing as $field ) {
			$names[] = $labels[ $field ] ?? $field;
		}

		echo esc_html(
			sprintf(
				/* translators: %s: comma separated list of field names. */
				__( 'Missing: %s', 'image-metadata' ),
				implode( ', ', $names )
			)
		);
	}
}
