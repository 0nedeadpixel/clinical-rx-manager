<?php
// Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

class RX_API_Endpoints {

    public function __construct() {
        add_action( 'rest_api_init', [ $this, 'register_clinical_routes' ] );
    }

    /**
     * Register the custom endpoints
     */
    public function register_clinical_routes() {
        $namespace = 'clinical-api/v1';

        // 1. Get Pending Users
        register_rest_route( $namespace, '/pending-users', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_pending_users' ],
            'permission_callback' => [ $this, 'check_api_permissions' ],
        ] );

        // 2. Download a specific user's file
        register_rest_route( $namespace, '/download-rx/(?P<id>\d+)', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'download_user_rx' ],
            'permission_callback' => [ $this, 'check_api_permissions' ],
        ] );

        // 3. Update a user's status
        register_rest_route( $namespace, '/update-status/(?P<id>\d+)', [
            'methods'             => 'POST',
            'callback'            => [ $this, 'update_user_status' ],
            'permission_callback' => [ $this, 'check_api_permissions' ],
        ] );

        // 4. NEW: Get Orders On-Hold for Pending Patients
        register_rest_route( $namespace, '/pending-orders', [
            'methods'             => 'GET',
            'callback'            => [ $this, 'get_pending_orders' ],
            'permission_callback' => [ $this, 'check_api_permissions' ],
        ] );
    }

    /**
     * Security Check
     */
    public function check_api_permissions() {
        return current_user_can( 'edit_users' );
    }

    /**
     * Endpoint 1: Return a JSON list of users needing review
     */
    public function get_pending_users( WP_REST_Request $request ) {
        $args = [
            'meta_key'   => '_rx_status',
            'meta_value' => 'pending',
            'fields'     => 'all',
        ];
        
        $user_query = new WP_User_Query( $args );
        $users = $user_query->get_results();
        
        $response_data = [];

        foreach ( $users as $user ) {
            $response_data[] = [
                'user_id'    => $user->ID,
                'first_name' => get_user_meta( $user->ID, 'billing_first_name', true ),
                'last_name'  => get_user_meta( $user->ID, 'billing_last_name', true ),
                'email'      => $user->user_email,
                'phone'      => get_user_meta( $user->ID, 'billing_phone', true ),
                'status'     => 'pending'
            ];
        }

        return new WP_REST_Response( $response_data, 200 );
    }

    /**
     * Endpoint 2: Stream the requested file securely
     */
    public function download_user_rx( WP_REST_Request $request ) {
        $user_id = $request->get_param( 'id' );
        $file_path = get_user_meta( $user_id, '_rx_secure_path', true );

        if ( ! $file_path || ! file_exists( $file_path ) ) {
            return new WP_Error( 'file_not_found', 'Prescription file not found for this user.', [ 'status' => 404 ] );
        }

        $mime_type = mime_content_type( $file_path );
        
        header( 'Content-Description: File Transfer' );
        header( 'Content-Type: ' . ( $mime_type ? $mime_type : 'application/octet-stream' ) );
        header( 'Content-Disposition: attachment; filename="' . basename( $file_path ) . '"' );
        header( 'Expires: 0' );
        header( 'Cache-Control: must-revalidate' );
        header( 'Pragma: public' );
        header( 'Content-Length: ' . filesize( $file_path ) );
        
        if ( ob_get_length() ) { ob_clean(); }
        flush();
        readfile( $file_path );
        exit;
    }

/**
     * Endpoint 3: Update the user's status AND auto-manage their held orders
     */
    public function update_user_status( WP_REST_Request $request ) {
        $user_id = $request->get_param( 'id' );
        $new_status = sanitize_text_field( $request->get_param( 'status' ) );

        $allowed_statuses = [ 'pending', 'approved', 'rejected' ];
        if ( ! in_array( $new_status, $allowed_statuses ) ) {
            return new WP_Error( 'invalid_status', 'Status must be pending, approved, or rejected.', [ 'status' => 400 ] );
        }

        $user = get_userdata( $user_id );
        if ( ! $user ) {
            return new WP_Error( 'invalid_user', 'User ID not found.', [ 'status' => 404 ] );
        }

        // 1. Update the patient's profile status
        update_user_meta( $user_id, '_rx_status', $new_status );

        // 2. Auto-manage any orders currently sitting "On Hold" for this patient
        $held_orders = wc_get_orders( [
            'customer' => $user_id,
            'status'   => 'on-hold',
            'limit'    => -1,
        ] );

        $orders_updated = 0;

        foreach ( $held_orders as $order ) {
            if ( $new_status === 'approved' ) {
                // Release the order to the shipping team!
                $order->update_status( 'processing', 'Clinical RX Manager: Patient prescription APPROVED via API. Order automatically released for fulfillment.' );
                $orders_updated++;
            } elseif ( $new_status === 'rejected' ) {
                // Leave on hold, but flag it for Meagan to refund
                $order->add_order_note( 'URGENT - Clinical RX Manager: Patient prescription REJECTED via API. Please contact patient or issue manual refund.' );
                $order->save();
            }
        }

        return new WP_REST_Response( [
            'success'        => true,
            'message'        => 'User ' . $user_id . ' status updated to ' . $new_status . '.',
            'user_id'        => $user_id,
            'status'         => $new_status,
            'orders_updated' => $orders_updated
        ], 200 );
    }

    /**
     * Endpoint 4: Get orders currently on-hold for pendng patients
     */
    public function get_pending_orders( WP_REST_Request $request ) {
        // Query WooCommerce for 'on-hold' orders
        $orders = wc_get_orders( [
            'status' => 'on-hold',
            'limit'  => -1, // Get all
        ] );

        $response_data = [];

        foreach ( $orders as $order ) {
            $user_id = $order->get_user_id();
            
            // Skip guest orders or orders without a user ID
            if ( ! $user_id ) continue;

            $rx_status = get_user_meta( $user_id, '_rx_status', true );

            // Only include the order if the user's RX is actually pending
            if ( $rx_status === 'pending' ) {
                
                $has_rx_item = false;
                $items_data = [];

                // Check items to flag clinical products
                foreach ( $order->get_items() as $item ) {
                    $product_id = $item->get_product_id();
                    $is_rx = has_term( 'rx-required', 'product_cat', $product_id );
                    
                    if ( $is_rx ) {
                        $has_rx_item = true;
                    }
                    
                    $items_data[] = [
                        'product_id' => $product_id,
                        'name'       => $item->get_name(),
                        'quantity'   => $item->get_quantity(),
                        'is_rx'      => $is_rx
                    ];
                }

                // Append to payload if it contains an RX item
                if ( $has_rx_item ) {
                    $response_data[] = [
                        'order_id'      => $order->get_id(),
                        'order_date'    => $order->get_date_created() ? $order->get_date_created()->date( 'Y-m-d H:i:s' ) : '',
                        'order_total'   => $order->get_total(),
                        'customer_name' => $order->get_billing_first_name() . ' ' . $order->get_billing_last_name(),
                        'user_id'       => $user_id,
                        'rx_status'     => $rx_status,
                        'items'         => $items_data
                    ];
                }
            }
        }

        return new WP_REST_Response( $response_data, 200 );
    }
}

// Initialize the class
new RX_API_Endpoints();