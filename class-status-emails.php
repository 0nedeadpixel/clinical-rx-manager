<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Status_Emails {

    public function __construct() {
        // Listen for ANY time a user's meta data is updated (via API or Admin Dashboard)
        add_action( 'updated_user_meta', [ $this, 'trigger_status_email' ], 10, 4 );
    }

    public function trigger_status_email( $meta_id, $user_id, $meta_key, $meta_value ) {
        // 1. We only care if the Prescription Status is what just changed
        if ( '_rx_status' !== $meta_key ) {
            return;
        }

        $user = get_userdata( $user_id );
        if ( ! $user ) return;

        // 2. The Spam Blocker: Prevent duplicate emails if the admin clicks "Update" multiple times
        $last_sent_status = get_user_meta( $user_id, '_rx_last_emailed_status', true );
        if ( $last_sent_status === $meta_value ) {
            return; // We already emailed them about this exact status, so stop here.
        }

        // 3. Update the spam blocker flag
        update_user_meta( $user_id, '_rx_last_emailed_status', $meta_value );

        // 4. Send the correct email
        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];
        
        if ( 'approved' === $meta_value ) {
            $this->send_approval_email( $user, $headers );
        } elseif ( 'rejected' === $meta_value ) {
            $this->send_rejection_email( $user, $headers );
        }
    }

    private function send_approval_email( $user, $headers ) {
        $subject = 'Great News: Your Prescription is Approved!';
        
        // --- CHANGE THIS LINK to your specific BioniCare product page ---
        $bionicare_url = site_url( '/bionicare-knee-system/' ); 
        
        ob_start();
        ?>
        <div style="font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e4e8; border-radius: 8px; background: #fafafa;">
            <div style="text-align: center; padding-bottom: 20px; border-bottom: 2px solid #eee;">
                <h2 style="color: #059669; margin: 0;">Prescription Approved</h2>
            </div>
            <div style="padding: 20px 0;">
                <p>Hello <?php echo esc_html( $user->first_name ); ?>,</p>
                <p>Great news! Our review team has verified and <strong>approved</strong> your prescription document.</p>
                <p>Your account is now fully verified. If you haven't completed your purchase yet, you can now check out securely.</p>
                
                <div style="text-align: center; margin: 35px 0;">
                    <a href="<?php echo esc_url( $bionicare_url ); ?>" style="background-color: #2271b1; color: #fff; padding: 14px 28px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px;">Order BioniCare Now</a>
                </div>
                
                <p style="font-size: 14px; color: #666;"><em>Note: If you already placed your order and it was on hold, it has been automatically released to our shipping team.</em></p>
            </div>
        </div>
        <?php
        $message = ob_get_clean();
        wp_mail( $user->user_email, $subject, $message, $headers );
    }

    private function send_rejection_email( $user, $headers ) {
        $subject = 'Action Required: Issue with your Prescription';
        $portal_url = wc_get_endpoint_url( 'my-prescription', '', wc_get_page_permalink( 'myaccount' ) );

        ob_start();
        ?>
        <div style="font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e4e8; border-radius: 8px; background: #fafafa;">
            <div style="text-align: center; padding-bottom: 20px; border-bottom: 2px solid #eee;">
                <h2 style="color: #dc2626; margin: 0;">Prescription Review Update</h2>
            </div>
            <div style="padding: 20px 0;">
                <p>Hello <?php echo esc_html( $user->first_name ); ?>,</p>
                <p>Our team reviewed the document you recently uploaded, but unfortunately, we are <strong>unable to approve it</strong> at this time.</p>
                <p>This usually happens if the document is blurry, expired, or missing the doctor's signature.</p>
                
                <div style="text-align: center; margin: 35px 0;">
                    <a href="<?php echo esc_url( $portal_url ); ?>" style="background-color: #dc2626; color: #fff; padding: 14px 28px; text-decoration: none; border-radius: 6px; font-weight: bold; font-size: 16px;">Upload a New File</a>
                </div>
                
                <p>If you believe this is a mistake or have questions, please reply directly to this email.</p>
            </div>
        </div>
        <?php
        $message = ob_get_clean();
        wp_mail( $user->user_email, $subject, $message, $headers );
    }
}

new RX_Status_Emails();