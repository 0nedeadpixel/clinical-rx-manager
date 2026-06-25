<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Order_Handler {

    public function __construct() {
        // 1. Intercept offline gateways (like Check or Cash on Delivery)
        add_action( 'woocommerce_checkout_order_processed', [ $this, 'hold_pending_rx_orders' ], 10, 3 );
        
        // 2. Intercept active payment gateways (Stripe, Auth.net, Credit Cards) that force "Processing"
        add_filter( 'woocommerce_payment_complete_order_status', [ $this, 'force_on_hold_after_payment' ], 99, 3 );
    }

    /**
     * Intercept standard checkouts
     */
    public function hold_pending_rx_orders( $order_id, $posted_data, $order ) {
        $this->apply_rx_hold( $order );
    }

    /**
     * Intercept payment gateways
     */
    public function force_on_hold_after_payment( $status, $order_id, $order ) {
        if ( $this->apply_rx_hold( $order ) ) {
            return 'on-hold'; // Force it to on-hold instead of processing
        }
        return $status; // Otherwise, let the gateway do its normal thing
    }

    /**
     * Helper function to check the order and apply the rules
     */
    private function apply_rx_hold( $order ) {
        $has_rx_item = false;
        
        foreach ( $order->get_items() as $item ) {
            if ( has_term( 'rx-required', 'product_cat', $item->get_product_id() ) ) {
                $has_rx_item = true;
                break;
            }
        }

        if ( $has_rx_item ) {
            $user_id = $order->get_user_id();
            if ( $user_id ) {
                $rx_status = get_user_meta( $user_id, '_rx_status', true );

                if ( $rx_status === 'pending' ) {
                    // Only update and add the note if it isn't already on hold
                    if ( $order->get_status() !== 'on-hold' ) {
                        $order->set_status( 'on-hold' );
                        $order->add_order_note( 'Clinical RX Manager: Payment successful, but patient prescription is currently pending review. Order securely held.' );
                        $order->save();
                    }
                    return true; // Tells the filter to return 'on-hold'
                }
            }
        }
        return false;
    }
}

new RX_Order_Handler();