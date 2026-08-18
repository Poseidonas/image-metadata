<?php
/**
 * Plugin Name:       Image Metadata
 * Plugin URI:        https://github.com/Poseidonas/image-metadata
 * Description:       Writes the alt text, caption and title of images in the media library using the AI provider already configured in WordPress. Existing values are never overwritten.
 * Version:           1.0.0
 * Requires at least: 7.0
 * Requires PHP:      8.0
 * Author:            George Vasiliades
 * Author URI:        https://github.com/Poseidonas
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       image-metadata
 * Domain Path:       /languages
 * Update URI:        https://github.com/Poseidonas/image-metadata
 */

declare(strict_types=1);

namespace ICXCNIKA\ImageMetadata;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const FILE   = __FILE__;
const SLUG   = 'image-metadata';
const OPTION = 'icxcnika_image_settings';
const USAGE  = 'icxcnika_image_usage';
const STATE  = 'icxcnika_image_state';
const REPO   = 'Poseidonas/image-metadata';

spl_autoload_register(
	static function ( string $class_name ): void {
		$prefix = __NAMESPACE__ . '\\';
		if ( ! str_starts_with( $class_name, $prefix ) ) {
			return;
		}
		$name = strtolower( str_replace( '_', '-', substr( $class_name, strlen( $prefix ) ) ) );
		$file = __DIR__ . '/includes/class-' . $name . '.php';
		if ( is_file( $file ) ) {
			require $file;
		}
	}
);

register_activation_hook( FILE, array( Plugin::class, 'activate' ) );
register_deactivation_hook( FILE, array( Plugin::class, 'deactivate' ) );

add_action( 'plugins_loaded', array( Plugin::class, 'boot' ) );
