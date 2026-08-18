<?php
declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

final class Settings {

	private const GROUP  = 'icxcnika_image';
	private const ACTION = 'icxcnika_image_bulk';

	public function register(): void {
		add_action( 'admin_menu', array( $this, 'add_menu' ) );
		add_action( 'admin_init', array( $this, 'register_settings' ) );
		add_action( 'admin_post_' . self::ACTION, array( $this, 'handle_bulk' ) );
		add_filter( 'plugin_action_links_' . plugin_basename( FILE ), array( $this, 'action_links' ) );
	}

	public function add_menu(): void {
		add_options_page(
			__( 'Image Metadata', 'image-metadata' ),
			__( 'Image Metadata', 'image-metadata' ),
			'manage_options',
			SLUG,
			array( $this, 'render' )
		);
	}

	public function action_links( array $links ): array {
		$url = admin_url( 'options-general.php?page=' . SLUG );
		array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'image-metadata' ) . '</a>' );
		return $links;
	}

	public function register_settings(): void {
		register_setting(
			self::GROUP,
			OPTION,
			array(
				'type'              => 'array',
				'sanitize_callback' => array( $this, 'sanitize' ),
				'default'           => Plugin::defaults(),
			)
		);
		foreach ( $this->sections() as $section => $title ) {
			add_settings_section( 'icxcnika_image_' . $section, $title, null, SLUG );
		}
		foreach ( $this->fields() as $key => $field ) {
			add_settings_field(
				$key,
				$field['label'],
				array( $this, 'render_field' ),
				SLUG,
				'icxcnika_image_' . $field['section'],
				array(
					'key'       => $key,
					'field'     => $field,
					'label_for' => OPTION . '-' . $key,
				)
			);
		}
	}

	public function sanitize( $input ): array {
		$input = is_array( $input ) ? $input : array();
		$clean = array();

		foreach ( Plugin::defaults() as $key => $fallback ) {
			if ( is_bool( $fallback ) ) {
				$clean[ $key ] = ! empty( $input[ $key ] );
				continue;
			}
			$clean[ $key ] = $input[ $key ] ?? $fallback;
		}

		return Plugin::normalize( $clean );
	}

	public function handle_bulk(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_die( esc_html__( 'You are not allowed to do this.', 'image-metadata' ) );
		}

		check_admin_referer( self::ACTION );

		$task = isset( $_POST['task'] ) ? sanitize_key( wp_unslash( (string) $_POST['task'] ) ) : '';

		if ( 'start' === $task ) {
			Queue::start();
		} elseif ( 'stop' === $task ) {
			Queue::stop();
		} elseif ( 'reset' === $task ) {
			Queue::stop();
			Queue::reset();
		}

		wp_safe_redirect( admin_url( 'options-general.php?page=' . SLUG ) );
		exit;
	}

	public function render_field( array $args ): void {
		$key    = $args['key'];
		$field  = $args['field'];
		$stored = Plugin::stored();
		$id     = OPTION . '-' . $key;
		$name   = OPTION . '[' . $key . ']';
		$value  = $stored[ $key ];

		switch ( $field['type'] ) {
			case 'number':
				printf(
					'<input type="number" class="small-text" id="%1$s" name="%2$s" value="%3$d" min="%4$d" max="%5$d" step="1" />',
					esc_attr( $id ),
					esc_attr( $name ),
					(int) $value,
					(int) $field['min'],
					(int) $field['max']
				);
				break;
			case 'textarea':
				printf(
					'<textarea id="%1$s" name="%2$s" rows="4" cols="60" class="large-text">%3$s</textarea>',
					esc_attr( $id ),
					esc_attr( $name ),
					esc_textarea( (string) $value )
				);
				break;
			case 'provider':
				$this->render_provider( $id, $name, (string) $value );
				break;
			default:
				printf(
					'<input type="checkbox" id="%1$s" name="%2$s" value="1" %3$s />',
					esc_attr( $id ),
					esc_attr( $name ),
					checked( ! empty( $value ), true, false )
				);
		}

		echo '<p class="description">' . esc_html( $field['description'] ) . '</p>';
	}

	private function render_provider( string $id, string $name, string $value ): void {
		echo '<select id="' . esc_attr( $id ) . '" name="' . esc_attr( $name ) . '">';
		echo '<option value="" ' . selected( '', $value, false ) . '>' . esc_html__( 'Whichever WordPress selects', 'image-metadata' ) . '</option>';

		foreach ( Generator::providers() as $provider_id => $provider ) {
			printf(
				'<option value="%1$s" %2$s>%3$s</option>',
				esc_attr( $provider_id ),
				selected( $provider_id, $value, false ),
				esc_html(
					$provider['active']
						? $provider['name']
						: sprintf(
							/* translators: %s: provider name. */
							__( '%s (no key configured)', 'image-metadata' ),
							$provider['name']
						)
				)
			);
		}

		echo '</select>';
	}

	public function render(): void {
		if ( ! current_user_can( 'manage_options' ) ) {
			return;
		}
		echo '<div class="wrap">';
		echo '<h1>' . esc_html( get_admin_page_title() ) . '</h1>';
		$this->render_status();
		echo '<form action="options.php" method="post">';
		settings_fields( self::GROUP );
		do_settings_sections( SLUG );
		submit_button();
		echo '</form>';
		$this->render_bulk();
		$this->render_footer();
		echo '</div>';
	}

	private function render_status(): void {
		$ready     = Generator::ready();
		$providers = Generator::providers();
		$active    = array();

		foreach ( $providers as $provider ) {
			if ( $provider['active'] ) {
				$active[] = $provider['name'];
			}
		}

		if ( $ready ) {
			$message = array() === $active
				? __( 'An AI provider is available.', 'image-metadata' )
				: sprintf(
					/* translators: %s: comma separated provider names. */
					__( 'Ready. Configured providers: %s.', 'image-metadata' ),
					implode( ', ', $active )
				);
			$message .= ' ' . __( 'Every image costs one request on your own provider account.', 'image-metadata' );
			$type     = 'info';
		} else {
			$message = sprintf(
				/* translators: %s: link to the Connectors screen. */
				__( 'No AI provider is configured, so nothing can be written yet. Add a key under %s.', 'image-metadata' ),
				'<a href="' . esc_url( admin_url( 'options-connectors.php' ) ) . '">' . esc_html__( 'Settings, Connectors', 'image-metadata' ) . '</a>'
			);
			$type = 'warning';
		}

		wp_admin_notice(
			$message,
			array(
				'type'               => $type,
				'additional_classes' => array( 'inline' ),
				'paragraph_wrap'     => true,
			)
		);
	}

	private function render_bulk(): void {
		$remaining = Queue::remaining();
		$usage     = Queue::usage();
		$settings  = Plugin::settings();

		echo '<h2>' . esc_html__( 'The existing library', 'image-metadata' ) . '</h2>';

		echo '<p class="description">' . esc_html(
			sprintf(
				/* translators: 1: number of images, 2: number written today, 3: daily limit. */
				__( 'Images not looked at yet: %1$d. Written today: %2$d of %3$d.', 'image-metadata' ),
				$remaining,
				(int) $usage['count'],
				(int) $settings['daily_limit']
			)
		) . '</p>';

		if ( Queue::running() ) {
			echo '<p class="description">' . esc_html(
				sprintf(
					/* translators: %d: batch size. */
					__( 'Running. %d images are handled each minute until the library is done or the daily limit is reached, after which it waits for the next day.', 'image-metadata' ),
					(int) $settings['batch_size']
				)
			) . '</p>';
		}

		echo '<form action="' . esc_url( admin_url( 'admin-post.php' ) ) . '" method="post">';
		echo '<input type="hidden" name="action" value="' . esc_attr( self::ACTION ) . '" />';
		wp_nonce_field( self::ACTION );

		if ( Queue::running() ) {
			echo '<button type="submit" name="task" value="stop" class="button button-secondary">' . esc_html__( 'Stop', 'image-metadata' ) . '</button> ';
		} else {
			echo '<button type="submit" name="task" value="start" class="button button-primary">' . esc_html__( 'Start writing metadata', 'image-metadata' ) . '</button> ';
		}

		echo '<button type="submit" name="task" value="reset" class="button button-secondary">' . esc_html__( 'Look at every image again', 'image-metadata' ) . '</button>';
		echo '</form>';

		echo '<p class="description">' . esc_html__( 'Looking at every image again clears the record of which images were already handled. Metadata that was written stays where it is, and images that already have every field are skipped again.', 'image-metadata' ) . '</p>';
	}

	private function render_footer(): void {
		$parts   = array();
		$parts[] = esc_html( sprintf( __( 'Version %s', 'image-metadata' ), Plugin::version() ) );

		if ( Registry::active() ) {
			$parts[] = esc_html( sprintf( __( 'Registered site: %s', 'image-metadata' ), home_url() ) );
			$parts[] = esc_html__( 'This plugin reports its installation URL to the author for support and update purposes.', 'image-metadata' );
		} else {
			$parts[] = esc_html( sprintf( __( 'Installed on: %s', 'image-metadata' ), home_url() ) );
		}

		$parts[] = '<a href="' . esc_url( 'https://github.com/' . REPO . '#readme' ) . '">' . esc_html__( 'Documentation', 'image-metadata' ) . '</a>';

		echo '<hr /><p class="description">' . wp_kses( implode( ' &middot; ', $parts ), array( 'a' => array( 'href' => array() ) ) ) . '</p>';
	}

	private function sections(): array {
		return array(
			'fields' => __( 'What is written', 'image-metadata' ),
			'when'   => __( 'When it runs', 'image-metadata' ),
			'limits' => __( 'Limits', 'image-metadata' ),
		);
	}

	private function fields(): array {
		return array(
			'do_alt'      => array(
				'section'     => 'fields',
				'type'        => 'checkbox',
				'label'       => __( 'Alt text', 'image-metadata' ),
				'description' => __( 'Written only when the image has no alt text at all.', 'image-metadata' ),
			),
			'do_caption'  => array(
				'section'     => 'fields',
				'type'        => 'checkbox',
				'label'       => __( 'Caption', 'image-metadata' ),
				'description' => __( 'Written only when the caption is empty. Captions are shown to visitors under the image.', 'image-metadata' ),
			),
			'do_title'    => array(
				'section'     => 'fields',
				'type'        => 'checkbox',
				'label'       => __( 'Title', 'image-metadata' ),
				'description' => __( 'Written only while the title is still the one WordPress made from the file name. A title someone typed is never replaced.', 'image-metadata' ),
			),
			'alt_length'  => array(
				'section'     => 'fields',
				'type'        => 'number',
				'label'       => __( 'Longest alt text', 'image-metadata' ),
				'description' => __( 'Characters. 125 is the length screen readers handle comfortably. Between 40 and 300.', 'image-metadata' ),
				'min'         => 40,
				'max'         => 300,
			),
			'instruction' => array(
				'section'     => 'fields',
				'type'        => 'textarea',
				'label'       => __( 'Instruction to the model', 'image-metadata' ),
				'description' => __( 'Leave empty to use the built in instruction. The language of the site is added automatically.', 'image-metadata' ),
			),
			'on_upload'   => array(
				'section'     => 'when',
				'type'        => 'checkbox',
				'label'       => __( 'Write metadata for new uploads', 'image-metadata' ),
				'description' => __( 'Thirty seconds after an image is added, so the upload itself is never held up. Off by default because each image costs a request.', 'image-metadata' ),
			),
			'provider'    => array(
				'section'     => 'when',
				'type'        => 'provider',
				'label'       => __( 'Provider', 'image-metadata' ),
				'description' => __( 'Keys are managed by WordPress under Settings, Connectors. This plugin never asks for a key of its own.', 'image-metadata' ),
			),
			'show_column' => array(
				'section'     => 'when',
				'type'        => 'checkbox',
				'label'       => __( 'Show a Metadata column in the media list', 'image-metadata' ),
				'description' => __( 'States which of the switched on fields each image is still missing.', 'image-metadata' ),
			),
			'daily_limit' => array(
				'section'     => 'limits',
				'type'        => 'number',
				'label'       => __( 'Images per day', 'image-metadata' ),
				'description' => __( 'Counted from midnight UTC across every route, including single images and new uploads. Between 1 and 5000.', 'image-metadata' ),
				'min'         => 1,
				'max'         => 5000,
			),
			'batch_size'  => array(
				'section'     => 'limits',
				'type'        => 'number',
				'label'       => __( 'Images per run', 'image-metadata' ),
				'description' => __( 'How many images the scheduled task handles each time it runs, roughly once a minute while it is running. Between 1 and 25.', 'image-metadata' ),
				'min'         => 1,
				'max'         => 25,
			),
			'min_size'    => array(
				'section'     => 'limits',
				'type'        => 'number',
				'label'       => __( 'Smallest image', 'image-metadata' ),
				'description' => __( 'Pixels. Images narrower or shorter than this are skipped, which keeps icons and spacers out. Zero switches the check off.', 'image-metadata' ),
				'min'         => 0,
				'max'         => 2000,
			),
		);
	}
}
