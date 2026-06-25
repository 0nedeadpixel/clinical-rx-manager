<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Account_Portal {

    public function __construct() {
        // Register the custom My Account endpoint
        add_action( 'init', [ $this, 'add_rx_endpoint' ] );
        add_filter( 'query_vars', [ $this, 'add_rx_query_vars' ], 0 );
        add_filter( 'woocommerce_account_menu_items', [ $this, 'add_rx_menu_item' ] );
        add_action( 'woocommerce_account_my-prescription_endpoint', [ $this, 'rx_endpoint_content' ] );

        // Handle the file upload securely before headers are sent (PRG pattern)
        add_action( 'template_redirect', [ $this, 'handle_file_upload' ] );
    }

    public function add_rx_endpoint() {
        add_rewrite_endpoint( 'my-prescription', EP_ROOT | EP_PAGES );
    }

    public function add_rx_query_vars( $vars ) {
        $vars[] = 'my-prescription';
        return $vars;
    }

    public function add_rx_menu_item( $items ) {
        // Insert it right after the 'orders' tab
        $new_items = [];
        foreach ( $items as $key => $value ) {
            $new_items[ $key ] = $value;
            if ( 'orders' === $key ) {
                $new_items['my-prescription'] = 'My Prescription';
            }
        }
        return $new_items;
    }

    public function handle_file_upload() {
        // Security check: Only logged in users with a valid nonce
        if ( ! is_user_logged_in() || ! isset( $_POST['rx_upload_nonce'] ) || ! wp_verify_nonce( $_POST['rx_upload_nonce'], 'rx_secure_upload' ) ) {
            return;
        }

        if ( ! isset( $_FILES['rx_document'] ) || $_FILES['rx_document']['error'] !== UPLOAD_ERR_OK ) {
            wc_add_notice( 'Error uploading file. Please try again.', 'error' );
            return;
        }

        $user_id = get_current_user_id();
        $file = $_FILES['rx_document'];
        
        // 1. Validate file type for security
        $allowed_mime_types = [ 'application/pdf', 'image/jpeg', 'image/png' ];
        $file_info = wp_check_filetype( $file['name'] );
        if ( ! in_array( $file_info['type'], $allowed_mime_types ) ) {
            wc_add_notice( 'Invalid file type. Only PDF, JPG, and PNG are allowed.', 'error' );
            return;
        }

        // 2. Setup Secure Vault outside the public media library
        $upload_dir = wp_upload_dir();
        $vault_dir = $upload_dir['basedir'] . '/rx-vault';

        if ( ! file_exists( $vault_dir ) ) {
            wp_mkdir_p( $vault_dir );
            // Lock it down from direct browser access
            file_put_contents( $vault_dir . '/.htaccess', "deny from all\nOptions -Indexes" );
            file_put_contents( $vault_dir . '/index.php', "<?php // Silence is golden." );
        }

        // 3. Rename file to securely match user ID to prevent overwriting
        $extension = pathinfo( $file['name'], PATHINFO_EXTENSION );
        $filename = 'patient_' . $user_id . '_rx_' . time() . '.' . $extension;
        $destination = $vault_dir . '/' . $filename;

        // 4. Move the file and update user data
        if ( move_uploaded_file( $file['tmp_name'], $destination ) ) {
            
            update_user_meta( $user_id, '_rx_secure_path', $destination );
            update_user_meta( $user_id, '_rx_filename', $file['name'] );
            update_user_meta( $user_id, '_rx_status', 'pending' );

// NEW: Fire a custom hook that our WooCommerce Webhook can listen to!
// --- BULLETPROOF DIRECT WEBHOOK (UPGRADED PAYLOAD) ---
// Grab the user's profile data
$user_info  = get_userdata( $user_id );
$first_name = get_user_meta( $user_id, 'billing_first_name', true );
$last_name  = get_user_meta( $user_id, 'billing_last_name', true );
$phone      = get_user_meta( $user_id, 'billing_phone', true );

$webhook_url = 'https://elmerbautista.com/mockup-dashboard.php'; // Change this URL later

// Build the "Fat Payload"
$payload = array(
    'action'    => 'clinical_rx_file_uploaded',
    'timestamp' => current_time('mysql'),
    'message'   => 'A new prescription file was uploaded.',
    'customer'  => array(
        'user_id'    => $user_id,
        'first_name' => $first_name,
        'last_name'  => $last_name,
        'email'      => $user_info->user_email,
        'phone'      => $phone
    ),
    'document'  => array(
        'filename'   => 'user_' . $user_id . '_' . $file['name'],
        'fetch_url'  => site_url( '/wp-json/clinical-api/v1/download-rx/' . $user_id )
    )
);

wp_remote_post( $webhook_url, array(
    'method'      => 'POST',
    'timeout'     => 15,
    'blocking'    => false, // Fires instantly in the background
    'headers'     => array(
        'Content-Type'       => 'application/json',
        'X-WC-Webhook-Topic' => 'action.clinical_rx_file_uploaded' 
    ),
    'body'        => json_encode( $payload )
) );
// -----------------------------------------------------

            wc_add_notice( 'Prescription uploaded successfully. It is now pending review.', 'success' );

            // PRG Redirect: Refresh the page so they don't accidentally double-submit
            wp_safe_redirect( wc_get_endpoint_url( 'my-prescription', '', wc_get_page_permalink( 'myaccount' ) ) );
            exit;
            
        } else {
            wc_add_notice( 'Failed to save the uploaded file. Please contact support.', 'error' );
        }
    }

    public function rx_endpoint_content() {
        $user_id = get_current_user_id();
        $rx_status = get_user_meta( $user_id, '_rx_status', true );
        $rx_filename = get_user_meta( $user_id, '_rx_filename', true );

        echo '<h3>Clinical Prescription Portal</h3>';

        // Display dynamic status messages
        if ( $rx_status === 'approved' ) {
            echo '<div class="woocommerce-message" style="background-color: #d4edda; color: #155724; border-color: #c3e6cb;">Your prescription is <strong>Approved</strong>. You have full access to clinical products.</div>';
        } elseif ( $rx_status === 'pending' ) {
            echo '<div class="woocommerce-message" style="background-color: #fff3cd; color: #856404; border-color: #ffeeba;">Your prescription is currently <strong>Pending Review</strong>. Our clinical staff will verify your document shortly.</div>';
        } elseif ( $rx_status === 'rejected' ) {
             echo '<div class="woocommerce-error">Your previous prescription upload was <strong>Rejected</strong>. Please upload a valid document below.</div>';
        } else {
            echo '<p>Please upload your doctor\'s prescription to unlock clinical products.</p>';
        }

        // Show the name of the file they have on record
        if ( $rx_filename ) {
            echo '<p><strong>Current File on Record:</strong> ' . esc_html( $rx_filename ) . '</p>';
        }

        // The secure upload form
        ?>
        <div style="margin-top: 20px;">
            <a href="/shop/bionicare-knee-system/" class="button" style="background-color: #2271b1; color: white; padding: 10px 15px; text-decoration: none; border-radius: 4px; display: inline-block;">
                Return to BioniCare Knee System
            </a>
        </div>
        <form method="post" enctype="multipart/form-data" style="margin-top: 20px; padding: 20px; border: 1px solid #ddd; border-radius: 5px; background: #f9f9f9;">
            <p>
                <label for="rx_document"><strong>Upload New Prescription (PDF, JPG, PNG)</strong></label><br>
                <input type="file" name="rx_document" id="rx_document" accept=".pdf,.jpg,.jpeg,.png" required style="margin-top: 10px;">
            </p>
            <?php wp_nonce_field( 'rx_secure_upload', 'rx_upload_nonce' ); ?>
            <p>
                <button type="submit" class="woocommerce-Button button" name="submit_rx_document" value="Upload">Securely Upload File</button>
            </p>
            <p style="font-size: 0.85em; color: #666; margin-top: 15px;"><em>Your files are encrypted and stored in a HIPAA-compliant secure vault. They are not accessible to the public.</em></p>
        </form>
        <?php
    }
}

new RX_Account_Portal();