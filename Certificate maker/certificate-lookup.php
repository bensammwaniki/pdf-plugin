<?php
/**
 * Plugin Name: Certificate Lookup & Download
 * Description: Lets visitors verify a certificate number and download a personalised certificate.
 * Version: 1.0.0
 * Requires at least: 6.0
 * Requires PHP: 7.4
 * Author: Memories Creative
 * Author URI: https://memoriescreative.com/
 * License: GPL-2.0-or-later
 * Text Domain: certificate-lookup
 */

defined( 'ABSPATH' ) || exit;

define( 'CLD_VERSION', '1.0.0' );
define( 'CLD_URL', plugin_dir_url( __FILE__ ) );
define( 'CLD_PATH', plugin_dir_path( __FILE__ ) );

if ( file_exists( CLD_PATH . 'vendor/autoload.php' ) ) {
	require_once CLD_PATH . 'vendor/autoload.php';
}

require_once CLD_PATH . 'includes/class-cld-database.php';
require_once CLD_PATH . 'includes/class-cld-pdf.php';
require_once CLD_PATH . 'includes/class-cld-admin.php';
require_once CLD_PATH . 'includes/class-cld-shortcode.php';

register_activation_hook( __FILE__, array( 'CLD_Database', 'activate' ) );

add_action( 'plugins_loaded', function() {
	CLD_Admin::init();
	CLD_Shortcode::init();
} );

// Backward compatibility function wrappers
if ( ! function_exists( 'cld_table_name' ) ) {
	function cld_table_name() {
		return CLD_Database::get_table_name();
	}
}

if ( ! function_exists( 'cld_get_certificate' ) ) {
	function cld_get_certificate( $certificate_number ) {
		return CLD_Database::get_certificate( $certificate_number );
	}
}

if ( ! function_exists( 'cld_render_image_preview' ) ) {
	function cld_render_image_preview( $certificate = null ) {
		return CLD_Shortcode::render_image_preview( $certificate );
	}
}
