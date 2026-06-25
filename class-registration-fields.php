<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_Registration_Fields {

    public function __construct() {
        // 1. Display the new input fields on the registration form
        add_action( 'woocommerce_register_form_start', [ $this, 'add_name_and_phone_fields' ] );
        
        // 2. Validate that the fields are not empty when they click Register
        add_action( 'woocommerce_register_post', [ $this, 'validate_required_fields' ], 10, 3 );
        
        // 3. Save the data to the new user's profile
        add_action( 'woocommerce_created_customer', [ $this, 'save_user_fields' ] );
    }

    /**
     * 1. Output the HTML for the custom fields
     */
    public function add_name_and_phone_fields() {
        ?>
        <p class="form-row form-row-first">
            <label for="reg_billing_first_name"><?php _e( 'First Name', 'clinical-rx-manager' ); ?> <span class="required">*</span></label>
            <input type="text" class="input-text" name="billing_first_name" id="reg_billing_first_name" value="<?php if ( ! empty( $_POST['billing_first_name'] ) ) esc_attr_e( $_POST['billing_first_name'] ); ?>" required />
        </p>
        
        <p class="form-row form-row-last">
            <label for="reg_billing_last_name"><?php _e( 'Last Name', 'clinical-rx-manager' ); ?> <span class="required">*</span></label>
            <input type="text" class="input-text" name="billing_last_name" id="reg_billing_last_name" value="<?php if ( ! empty( $_POST['billing_last_name'] ) ) esc_attr_e( $_POST['billing_last_name'] ); ?>" required />
        </p>
        
        <div class="clear"></div>

        <p class="form-row form-row-wide">
            <label for="reg_billing_phone"><?php _e( 'Phone Number', 'clinical-rx-manager' ); ?> <span class="required">*</span></label>
            <input type="tel" class="input-text" name="billing_phone" id="reg_billing_phone" value="<?php if ( ! empty( $_POST['billing_phone'] ) ) esc_attr_e( $_POST['billing_phone'] ); ?>" required />
        </p>
        <?php
    }

    /**
     * 2. Server-side validation to ensure fields aren't bypassed
     */
    public function validate_required_fields( $username, $email, $validation_errors ) {
        if ( isset( $_POST['billing_first_name'] ) && empty( trim( $_POST['billing_first_name'] ) ) ) {
            $validation_errors->add( 'billing_first_name_error', __( '<strong>Error</strong>: First name is required.', 'clinical-rx-manager' ) );
        }
        if ( isset( $_POST['billing_last_name'] ) && empty( trim( $_POST['billing_last_name'] ) ) ) {
            $validation_errors->add( 'billing_last_name_error', __( '<strong>Error</strong>: Last name is required.', 'clinical-rx-manager' ) );
        }
        if ( isset( $_POST['billing_phone'] ) && empty( trim( $_POST['billing_phone'] ) ) ) {
            $validation_errors->add( 'billing_phone_error', __( '<strong>Error</strong>: Phone number is required.', 'clinical-rx-manager' ) );
        }
        return $validation_errors;
    }

    /**
     * 3. Save the data to the User Meta table
     */
    public function save_user_fields( $customer_id ) {
        if ( isset( $_POST['billing_first_name'] ) ) {
            // Save as standard WordPress First Name
            update_user_meta( $customer_id, 'first_name', sanitize_text_field( $_POST['billing_first_name'] ) );
            // Save as WooCommerce Billing First Name
            update_user_meta( $customer_id, 'billing_first_name', sanitize_text_field( $_POST['billing_first_name'] ) );
        }
        if ( isset( $_POST['billing_last_name'] ) ) {
            update_user_meta( $customer_id, 'last_name', sanitize_text_field( $_POST['billing_last_name'] ) );
            update_user_meta( $customer_id, 'billing_last_name', sanitize_text_field( $_POST['billing_last_name'] ) );
        }
        if ( isset( $_POST['billing_phone'] ) ) {
            update_user_meta( $customer_id, 'billing_phone', sanitize_text_field( $_POST['billing_phone'] ) );
        }
    }
}

// Initialize the class
new RX_Registration_Fields();