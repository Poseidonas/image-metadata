<?php
declare(strict_types=1);

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

$icxcnika_image_cleanup = static function (): void {
	global $wpdb;

	delete_option( 'icxcnika_image_settings' );
	delete_option( 'icxcnika_image_usage' );
	delete_option( 'icxcnika_image_state' );
	delete_option( 'icxcnika_image_registry_key' );
	delete_transient( 'icxcnika_image_release' );
	wp_clear_scheduled_hook( 'icxcnika_image_registry_ping' );
	wp_unschedule_hook( 'icxcnika_image_batch' );
	wp_unschedule_hook( 'icxcnika_image_single' );

	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_icxcnika_image_status' ) );
	$wpdb->delete( $wpdb->postmeta, array( 'meta_key' => '_icxcnika_image_error' ) );
};

if ( is_multisite() ) {
	$icxcnika_image_sites = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( $icxcnika_image_sites as $icxcnika_image_site_id ) {
		switch_to_blog( (int) $icxcnika_image_site_id );
		$icxcnika_image_cleanup();
		restore_current_blog();
	}
} else {
	$icxcnika_image_cleanup();
}
