<?php
declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

final class Queue {

	public const BATCH_HOOK  = 'icxcnika_image_batch';
	public const SINGLE_HOOK = 'icxcnika_image_single';

	public const GAP = 60;

	public static function register(): void {
		add_action( self::BATCH_HOOK, array( self::class, 'run_batch' ) );
		add_action( self::SINGLE_HOOK, array( self::class, 'run_single' ) );
	}

	public static function running(): bool {
		$state = get_option( STATE, array() );
		return is_array( $state ) && ! empty( $state['running'] );
	}

	public static function start(): void {
		update_option( STATE, array( 'running' => true ), false );
		self::schedule_next( 10 );
	}

	private static function schedule_next( int $delay ): void {
		if ( ! wp_next_scheduled( self::BATCH_HOOK ) ) {
			wp_schedule_single_event( time() + $delay, self::BATCH_HOOK );
		}
	}

	public static function stop(): void {
		update_option( STATE, array( 'running' => false ), false );
		wp_clear_scheduled_hook( self::BATCH_HOOK );
	}

	public static function run_single( $attachment_id ): void {
		$attachment_id = (int) $attachment_id;

		if ( $attachment_id <= 0 || self::limit_reached() ) {
			return;
		}

		Generator::run( $attachment_id );
	}

	public static function run_batch(): void {
		if ( ! self::running() ) {
			self::stop();
			return;
		}

		$settings = Plugin::settings();
		$pending  = self::pending( (int) $settings['batch_size'] );

		if ( array() === $pending ) {
			self::stop();
			return;
		}

		foreach ( $pending as $attachment_id ) {
			if ( self::limit_reached() ) {
				self::schedule_next( self::next_day_gap() );
				return;
			}
			Generator::run( (int) $attachment_id );
		}

		if ( self::remaining() > 0 ) {
			self::schedule_next( self::GAP );
			return;
		}

		self::stop();
	}

	private static function next_day_gap(): int {
		$midnight = strtotime( 'tomorrow midnight UTC' );
		$gap      = is_int( $midnight ) ? $midnight - time() : DAY_IN_SECONDS;
		return max( self::GAP, $gap );
	}

	public static function pending( int $number ): array {
		$query = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => Generator::TYPES,
				'posts_per_page'         => $number,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'DESC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Generator::STATUS_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return array_map( 'intval', $query->posts );
	}

	public static function remaining(): int {
		$query = new \WP_Query(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'inherit',
				'post_mime_type'         => Generator::TYPES,
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'update_post_term_cache' => false,
				'meta_query'             => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query
					array(
						'key'     => Generator::STATUS_META,
						'compare' => 'NOT EXISTS',
					),
				),
			)
		);

		return (int) $query->found_posts;
	}

	public static function usage(): array {
		$usage = get_option( USAGE, array() );
		$today = gmdate( 'Y-m-d' );

		if ( ! is_array( $usage ) || ( $usage['date'] ?? '' ) !== $today ) {
			return array(
				'date'  => $today,
				'count' => 0,
			);
		}

		return array(
			'date'  => $today,
			'count' => (int) ( $usage['count'] ?? 0 ),
		);
	}

	public static function count_usage(): void {
		$usage = self::usage();
		++$usage['count'];
		update_option( USAGE, $usage, false );
	}

	public static function limit_reached(): bool {
		$limit = (int) Plugin::settings()['daily_limit'];
		return self::usage()['count'] >= $limit;
	}

	public static function reset(): void {
		global $wpdb;

		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => Generator::STATUS_META ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
		$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => Generator::ERROR_META ) ); // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key

		wp_cache_set_posts_last_changed();
	}
}
