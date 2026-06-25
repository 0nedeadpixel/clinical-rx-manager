<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Product_Bouncer {

    public function __construct() {
        add_filter( 'woocommerce_is_purchasable', [ $this, 'enforce_rx_requirement' ], 9999, 2 );
        add_action( 'woocommerce_single_product_summary', [ $this, 'show_rx_product_messaging' ], 35 );
    }

    /**
     * 1. The Core Logic (Updated to allow pending users)
     */
    public function enforce_rx_requirement( $is_purchasable, $product ) {
        if ( has_term( 'rx-required', 'product_cat', $product->get_id() ) ) {
            if ( ! is_user_logged_in() ) {
                return false;
            }
            
            $rx_status = get_user_meta( get_current_user_id(), '_rx_status', true );
            
            // Allow if approved OR pending. Block if empty/missing.
            if ( ! in_array( $rx_status, [ 'pending', 'approved' ] ) ) {
                return false;
            }
        }
        return $is_purchasable;
    }

    /**
     * 2. The Frontend UI
     */
    public function show_rx_product_messaging() {
        global $product;

        if ( has_term( 'rx-required', 'product_cat', $product->get_id() ) ) {
            
            $hide_button_css = '<style> form.cart, .single_add_to_cart_button, .bricks-add-to-cart, .add-to-cart-button, .add-to-cart-container { display: none !important; } </style>';
            $portal_url = wc_get_endpoint_url( 'my-prescription', '', wc_get_page_permalink( 'myaccount' ) );

            // Scenario A: Guest User (Logged out)
            if ( ! is_user_logged_in() ) {
                $account_url = get_permalink( wc_get_page_id( 'myaccount' ) );
                echo $hide_button_css;
                echo '<div class="rx-notice rx-guest" style="margin: 20px 0; padding: 15px; border-left: 4px solid #2271b1; background: #f0f6fc;">';
                echo '<strong>Prescription Required:</strong> You must <a href="' . esc_url( $account_url ) . '">log in or register</a> to securely upload your doctor\'s prescription and unlock this clinical product.';
                echo '</div>';
                return;
            }

            $rx_status = get_user_meta( get_current_user_id(), '_rx_status', true );

            // Scenario B: Logged in, Pending Review (NO CSS KILLSWITCH HERE)
            if ( $rx_status === 'pending' ) {
                echo '<div class="rx-notice rx-pending" style="margin: 20px 0; padding: 15px; border-left: 4px solid #ffc107; background: #fff3cd; color: #856404;">';
                echo '<strong>Status: Pending Review.</strong> You may purchase this item now to secure your order. Your shipment will be placed on hold and processed as soon as our clinic verifies your prescription. <a href="' . esc_url( $portal_url ) . '">View Upload Status</a>.';
                echo '</div>';
            
            // Scenario C: Logged in, Missing RX
            } elseif ( $rx_status !== 'approved' ) {
                echo $hide_button_css;
                echo '<div class="rx-notice rx-missing" style="margin: 20px 0; padding: 15px; border-left: 4px solid #dc3232; background: #fcf0f1; color: #b32d2e;">';
                echo '<strong>Prescription Required:</strong> You must upload a prescription before you can secure this item. <br><br><a href="' . esc_url( $portal_url ) . '" class="button">Upload Prescription Now</a>';
                echo '</div>';
            }
        }
    }
}

new RX_Product_Bouncer();