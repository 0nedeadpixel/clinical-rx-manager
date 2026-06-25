<?php
/**
 * Plugin Name: Clinical RX Upload Manager
 * Plugin URI:  https://elmerbautista.com
 * Description: HIPAA-compliant prescription upload requirement for specialized clinical products. Bypasses the public media library for secure storage.
 * Version:     1.0.3
 * Author:      Elmer B
 * Author URI:  https://elmerbautista.com
 * Text Domain: clinical-rx-manager
 */

// Exit if accessed directly to prevent unauthorized URL execution
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// Define plugin constants so we can easily reference paths later
define( 'RX_UPLOAD_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'RX_UPLOAD_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

/**
 * Activation Hook: Set up the secure vault
 * This runs ONLY ONCE when you click "Activate" in the WordPress dashboard.
 */
register_activation_hook( __FILE__, 'rx_upload_manager_activate' );

function rx_upload_manager_activate() {
    // Locate the standard WordPress uploads folder path
    $upload_dir = wp_upload_dir();
    $secure_dir = $upload_dir['basedir'] . '/rx_secure_vault';

    // If our secure vault doesn't exist yet, build it
    if ( ! file_exists( $secure_dir ) ) {
        wp_mkdir_p( $secure_dir );
        
        // Drop in the security files to block all direct web traffic
        file_put_contents( $secure_dir . '/.htaccess', 'deny from all' );
        file_put_contents( $secure_dir . '/index.php', '<?php // Silence is golden.' );
    }
}

/**
 * Include the functional classes
 */
require_once RX_UPLOAD_PLUGIN_DIR . 'class-account-rx-portal.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-registration-fields.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-email-verification.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-admin-approval.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-product-bouncer.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-api-endpoints.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-order-handler.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-status-emails.php';
require_once RX_UPLOAD_PLUGIN_DIR . 'class-fulfillment-emails.php';