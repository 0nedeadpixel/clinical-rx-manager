<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Email_Verification {

    public function __construct() {
        // 1. Prevent WooCommerce from auto-logging in after registration
        add_filter( 'woocommerce_registration_auth_new_customer', '__return_false' );
        
        // 2. Generate token and send email when account is created
        add_action( 'woocommerce_created_customer', [ $this, 'send_verification_email' ] );
        
        // 3. Show a "Check your email" notice after they click register
        add_filter( 'woocommerce_registration_redirect', [ $this, 'redirect_to_check_email_notice' ] );
        
        // 4. Block login if email isn't verified
        add_filter( 'wp_authenticate_user', [ $this, 'prevent_unverified_login' ], 10, 2 );
        
        // 5. Catch the verification link when clicked
        add_action( 'init', [ $this, 'process_verification_link' ] );

        // 6. Redirect logged-in users who haven't uploaded an RX straight to the portal
        add_filter( 'woocommerce_login_redirect', [ $this, 'redirect_to_rx_portal' ], 99, 2 );
    }

/**
     * 2. Create the security token and send the HTML email
     */
    public function send_verification_email( $customer_id ) {
        // Generate a random 20-character token
        $token = wp_generate_password( 20, false );
        
        // Save the token and set their status to unverified (0)
        update_user_meta( $customer_id, '_rx_verify_token', $token );
        update_user_meta( $customer_id, '_rx_is_verified', 0 );

        // Build the URL
        $user = get_userdata( $customer_id );
        $verify_url = add_query_arg( [
            'rx_verify' => $token,
            'uid'       => $customer_id
        ], wc_get_page_permalink( 'myaccount' ) );

        $subject = 'Action Required: Verify Your Email to Upload Prescription';
        
        // Tell WordPress this is an HTML email
        $headers = array( 'Content-Type: text/html; charset=UTF-8' );

        // Build the HTML template using an output buffer for clean formatting
        ob_start();
        ?>
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset="UTF-8">
            <title>Verify Your Email</title>
        </head>
        <body style="margin: 0; padding: 0; background-color: #f4f7f6; font-family: Arial, sans-serif; color: #333333;">
            <table width="100%" border="0" cellspacing="0" cellpadding="0" style="background-color: #f4f7f6; padding: 40px 0;">
                <tr>
                    <td align="center">
                        <table width="600" border="0" cellspacing="0" cellpadding="0" style="background-color: #ffffff; border-radius: 8px; overflow: hidden; box-shadow: 0 4px 10px rgba(0,0,0,0.05);">
                            <tr>
                                <td style="background-color: #005b9f; padding: 30px; text-align: center;">
                                    <h1 style="color: #ffffff; margin: 0; font-size: 24px; font-weight: normal;">Account Verification</h1>
                                </td>
                            </tr>
                            <tr>
                                <td style="padding: 40px 30px;">
                                    <p style="font-size: 16px; line-height: 1.6; margin-top: 0;">Hello <?php echo esc_html( $user->first_name ); ?>,</p>
                                    <p style="font-size: 16px; line-height: 1.6;">Thank you for registering. To ensure the security of your account and medical documents, please verify your email address.</p>
                                    <p style="font-size: 16px; line-height: 1.6;">Once verified, you will be able to securely upload your prescription and gain access to clinical products.</p>
                                    
                                    <table border="0" cellspacing="0" cellpadding="0" style="margin: 30px auto;">
                                        <tr>
                                            <td align="center" style="border-radius: 4px; background-color: #28a745;">
                                                <a href="<?php echo esc_url( $verify_url ); ?>" target="_blank" style="font-size: 16px; font-weight: bold; color: #ffffff; text-decoration: none; padding: 14px 28px; border-radius: 4px; border: 1px solid #28a745; display: inline-block;">Verify Email & Upload RX</a>
                                            </td>
                                        </tr>
                                    </table>
                                    
                                    <p style="font-size: 14px; color: #666666; line-height: 1.5; margin-bottom: 0;">If you did not create an account, you can safely ignore this email.</p>
                                </td>
                            </tr>
                            <tr>
                                <td style="background-color: #f9f9f9; padding: 20px 30px; text-align: center; border-top: 1px solid #eeeeee;">
                                    <p style="font-size: 12px; color: #999999; margin: 0;">Secure Clinical Portal &bull; Please do not reply to this automated message.</p>
                                </td>
                            </tr>
                        </table>
                    </td>
                </tr>
            </table>
        </body>
        </html>
        <?php
        $message = ob_get_clean();

        // Send the email
        wp_mail( $user->user_email, $subject, $message, $headers );
    }

    /**
     * 3. Redirect them to the login page with a success message
     */
    public function redirect_to_check_email_notice() {
        wc_add_notice( __( 'Account created! <strong>You must verify your email address before you can log in.</strong> Please check your inbox for the verification link.', 'clinical-rx-manager' ), 'notice' );
        return wc_get_page_permalink( 'myaccount' );
    }

    /**
     * 4. Stop them if they try to log in normally without verifying
     */
    public function prevent_unverified_login( $user, $password ) {
        $is_verified = get_user_meta( $user->ID, '_rx_is_verified', true );
        
        // If the meta exists and is exactly 0, block them
        if ( $is_verified === '0' ) {
            return new WP_Error( 'unverified_email', __( '<strong>Error:</strong> Your email has not been verified yet. Please check your inbox for the verification link.', 'clinical-rx-manager' ) );
        }
        return $user;
    }

    /**
     * 5. Process the link when they click it in their email
     */
    public function process_verification_link() {
        if ( isset( $_GET['rx_verify'] ) && isset( $_GET['uid'] ) ) {
            $user_id = absint( $_GET['uid'] );
            $token   = sanitize_text_field( $_GET['rx_verify'] );
            
            $saved_token = get_user_meta( $user_id, '_rx_verify_token', true );

            // If the token matches, verify them!
            if ( $token === $saved_token ) {
                update_user_meta( $user_id, '_rx_is_verified', 1 );
                delete_user_meta( $user_id, '_rx_verify_token' ); // Clean up token

                // Auto-log them in
                wp_set_current_user( $user_id );
                wp_set_auth_cookie( $user_id );

                // Add a welcome notice
                wc_add_notice( __( 'Email verified successfully! Please upload your doctor\'s prescription below to unlock clinical products.', 'clinical-rx-manager' ), 'success' );

                // Send them straight to the Prescription Tab
                wp_safe_redirect( wc_get_endpoint_url( 'my-prescription', '', wc_get_page_permalink( 'myaccount' ) ) );
                exit;
            } else {
                wc_add_notice( __( 'Invalid or expired verification link.', 'clinical-rx-manager' ), 'error' );
            }
        }
    }

    /**
     * 6. The "Front and Center" Redirect for future logins
     */
    public function redirect_to_rx_portal( $redirect, $user ) {
        // Check if they have uploaded an RX yet
        $rx_status = get_user_meta( $user->ID, '_rx_status', true );
        
        // If they haven't uploaded anything, bypass the dashboard and take them to the upload tab
        if ( empty( $rx_status ) ) {
            return wc_get_endpoint_url( 'my-prescription', '', wc_get_page_permalink( 'myaccount' ) );
        }
        
        return $redirect;
    }
}

// Initialize the class
new RX_Email_Verification();