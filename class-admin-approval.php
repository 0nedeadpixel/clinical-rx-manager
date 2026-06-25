<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Admin_Approval {

    public function __construct() {
        // 1. Show the custom fields on the WP Admin User Profile screen
        add_action( 'show_user_profile', [ $this, 'rx_user_profile_fields' ] );
        add_action( 'edit_user_profile', [ $this, 'rx_user_profile_fields' ] );

        // 2. Save the status when the admin clicks "Update User"
        add_action( 'personal_options_update', [ $this, 'save_rx_user_profile_fields' ] );
        add_action( 'edit_user_profile_update', [ $this, 'save_rx_user_profile_fields' ] );

        // 3. Handle the secure file download for the admin
        add_action( 'admin_post_download_admin_rx', [ $this, 'process_admin_download' ] );
    }

    /**
     * 1. The UI for the User Profile screen in the WP Dashboard
     */
    public function rx_user_profile_fields( $user ) {
        // Only allow admins and shop managers to see this
        if ( ! current_user_can( 'edit_user', $user->ID ) ) {
            return;
        }

        $status = get_user_meta( $user->ID, '_rx_status', true );
        $file_path = get_user_meta( $user->ID, '_rx_secure_path', true );
        ?>
        <h3><?php _e( 'Clinical Prescription Management', 'clinical-rx-manager' ); ?></h3>
        <table class="form-table">
            <tr>
                <th><label for="rx_status"><?php _e( 'Prescription Status', 'clinical-rx-manager' ); ?></label></th>
                <td>
                    <select name="rx_status" id="rx_status">
                        <option value="" <?php selected( $status, '' ); ?>>No File Uploaded / Incomplete</option>
                        <option value="pending" <?php selected( $status, 'pending' ); ?>>Pending Review (Needs Action)</option>
                        <option value="approved" <?php selected( $status, 'approved' ); ?>>Approved (Cleared to Buy)</option>
                    </select>
                    <p class="description">Change to "Approved" to unlock clinical products for this patient.</p>
                </td>
            </tr>
            <tr>
                <th><label>Patient Document</label></th>
                <td>
                    <?php if ( $file_path && file_exists( $file_path ) ) : ?>
                        <?php 
                            // Create a secure admin-only download link
                            $download_url = wp_nonce_url( admin_url( 'admin-post.php?action=download_admin_rx&uid=' . $user->ID ), 'download_rx_nonce' ); 
                        ?>
                        <a href="<?php echo esc_url( $download_url ); ?>" class="button button-primary">Download Secure Prescription</a>
                    <?php else : ?>
                        <p style="color: #d63638;"><strong>No prescription file found in the secure vault for this patient.</strong></p>
                    <?php endif; ?>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * 2. Save the dropdown selection
     */
    public function save_rx_user_profile_fields( $user_id ) {
        if ( ! current_user_can( 'edit_user', $user_id ) ) {
            return false;
        }

        if ( isset( $_POST['rx_status'] ) ) {
            update_user_meta( $user_id, '_rx_status', sanitize_text_field( $_POST['rx_status'] ) );
        }
    }

    /**
     * 3. securely stream the file to the Admin
     */
    public function process_admin_download() {
        // Security check: Must be an admin/manager and have the correct nonce
        if ( ! isset( $_GET['uid'] ) || ! current_user_can( 'edit_users' ) ) {
            wp_die( 'Unauthorized access.' );
        }
        check_admin_referer( 'download_rx_nonce' );

        $user_id = absint( $_GET['uid'] );
        $file_path = get_user_meta( $user_id, '_rx_secure_path', true );

        if ( ! $file_path || ! file_exists( $file_path ) ) {
            wp_die( 'File not found on the server. It may have been deleted.' );
        }

        // Determine file type and force the browser to download it
        $mime_type = mime_content_type( $file_path );
        header( 'Content-Description: File Transfer' );
        header( 'Content-Type: ' . ( $mime_type ? $mime_type : 'application/octet-stream' ) );
        header( 'Content-Disposition: attachment; filename="' . basename( $file_path ) . '"' );
        header( 'Expires: 0' );
        header( 'Cache-Control: must-revalidate' );
        header( 'Pragma: public' );
        header( 'Content-Length: ' . filesize( $file_path ) );
        
        if ( ob_get_length() ) { 
            ob_clean(); 
        }
        flush();
        readfile( $file_path );
        exit;
    }
}

// Initialize the class
new RX_Admin_Approval();