<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Fulfillment_Emails {

    public function __construct() {
        // Listen for when WooCommerce changes an order to "Completed"
        add_action( 'woocommerce_order_status_completed', [ $this, 'send_custom_completion_email' ], 10, 1 );
    }

    public function send_custom_completion_email( $order_id ) {
        $order = wc_get_order( $order_id );
        if ( ! $order ) return;

        $first_name = $order->get_billing_first_name();
        $email      = $order->get_billing_email();

        // Check if the team (or the ERP) saved a tracking number to this order
        $tracking_number = $order->get_meta( '_rx_tracking_number', true );

        $subject = 'Your Order Has Shipped!';
        $headers = [ 'Content-Type: text/html; charset=UTF-8' ];

        ob_start();
        ?>
        <div style="font-family: Arial, sans-serif; color: #333; max-width: 600px; margin: 0 auto; padding: 20px; border: 1px solid #e1e4e8; border-radius: 8px; background: #fafafa;">
            <div style="text-align: center; padding-bottom: 20px; border-bottom: 2px solid #eee;">
                <h2 style="color: #059669; margin: 0;">Order Shipped</h2>
            </div>
            <div style="padding: 20px 0;">
                <p>Hello <?php echo esc_html( $first_name ); ?>,</p>
                <p>Great news! Your order (#<?php echo esc_html( $order_id ); ?>) has been fulfilled by our team and is on its way to you.</p>

                <?php 
                // OPTIONAL TRACKING BLOCK: Only shows up if a tracking number exists!
                if ( ! empty( $tracking_number ) ) : 
                ?>
                    <div style="background: #eef2f5; padding: 15px; border-radius: 6px; margin: 20px 0; text-align: center;">
                        <p style="margin: 0; font-size: 14px; color: #666;">Tracking Number:</p>
                        <p style="margin: 5px 0 0 0; font-size: 18px; font-weight: bold; color: #2271b1;">
                            <?php echo esc_html( $tracking_number ); ?>
                        </p>
                    </div>
                <?php endif; ?>

                <p>If you have any questions about your device or delivery, please reply directly to this email.</p>
            </div>
        </div>
        <?php
        $message = ob_get_clean();
        wp_mail( $email, $subject, $message, $headers );
    }
}

new RX_Fulfillment_Emails();