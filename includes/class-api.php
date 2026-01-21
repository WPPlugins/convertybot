<?php
/**
 * REST API class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_API {
    
    private static $instance = null;
    
    /**
     * Get single instance
     */
    public static function get_instance() {
        if (null === self::$instance) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Constructor
     */
    private function __construct() {
        add_action('rest_api_init', array($this, 'register_routes'));
    }
    
    /**
     * Register REST API routes
     */
    public function register_routes() {
        $namespace = 'convertybot/v1';
        
        // Chat endpoints
        register_rest_route($namespace, '/chat/session', array(
            'methods' => 'POST',
            'callback' => array($this, 'start_chat_session'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        register_rest_route($namespace, '/chat/message', array(
            'methods' => 'POST',
            'callback' => array($this, 'send_message'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        register_rest_route($namespace, '/chat/history/(?P<session_id>[a-zA-Z0-9\-]+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_chat_history'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        // Product endpoints
        register_rest_route($namespace, '/products', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_products'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        register_rest_route($namespace, '/products/(?P<id>\d+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_product'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        register_rest_route($namespace, '/products/search', array(
            'methods' => 'GET',
            'callback' => array($this, 'search_products'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        // Analytics endpoints
        register_rest_route($namespace, '/analytics/sessions', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_session_analytics'),
            'permission_callback' => array($this, 'get_admin_permissions_check'),
        ));
        
        register_rest_route($namespace, '/analytics/conversions', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_conversion_analytics'),
            'permission_callback' => array($this, 'get_admin_permissions_check'),
        ));
        
        // Engagement endpoints
        register_rest_route($namespace, '/engagement', array(
            'methods' => 'POST',
            'callback' => array($this, 'track_engagement'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        // Coupon endpoints
        register_rest_route($namespace, '/coupons/generate', array(
            'methods' => 'POST',
            'callback' => array($this, 'generate_coupon'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));
        
        register_rest_route($namespace, '/coupons/validate/(?P<code>[a-zA-Z0-9_]+)', array(
            'methods' => 'GET',
            'callback' => array($this, 'validate_coupon'),
            'permission_callback' => array($this, 'get_permissions_check'),
        ));

        // ✅ NEW: Endpoint for backend to store generated coupons in WordPress DB
        register_rest_route($namespace, '/coupons/store', array(
            'methods' => 'POST',
            'callback' => array($this, 'store_backend_coupon'),
            'permission_callback' => array($this, 'webhook_permissions_check'),
        ));

        // Admin endpoints
        register_rest_route($namespace, '/admin/stats', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_dashboard_stats'),
            'permission_callback' => array($this, 'get_admin_permissions_check'),
        ));
        
        register_rest_route($namespace, '/admin/sessions', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_admin_sessions'),
            'permission_callback' => array($this, 'get_admin_permissions_check'),
        ));
        
        // Webhook endpoint for backend integration
        register_rest_route($namespace, '/webhook/message', array(
            'methods' => 'POST',
            'callback' => array($this, 'webhook_message'),
            'permission_callback' => array($this, 'webhook_permissions_check'),
        ));
    }
    
    /**
     * Permissions check for general endpoints
     */
    public function get_permissions_check($request) {
        // Check if request has valid session or nonce
        $nonce = $request->get_header('X-WP-Nonce');
        if ($nonce && wp_verify_nonce($nonce, 'wp_rest')) {
            return true;
        }
        
        // Check for AJAX nonce
        $ajax_nonce = $request->get_param('nonce');
        if ($ajax_nonce && wp_verify_nonce($ajax_nonce, 'convertybot_frontend_nonce')) {
            return true;
        }
        
        // Allow unauthenticated access for public chat endpoints (guests)
        $route = $request->get_route();
        $public_routes = ['/convertybot/v1/chat', '/convertybot/v1/session'];
        
        foreach ($public_routes as $public_route) {
            if (strpos($route, $public_route) !== false) {
                return true;
            }
        }
        
        // Require authentication for all other endpoints
        return is_user_logged_in() || current_user_can('read');
    }
    
    /**
     * Permissions check for admin endpoints
     */
    public function get_admin_permissions_check($request) {
        return current_user_can('manage_options');
    }
    
    /**
     * Permissions check for webhook endpoints
     */
    public function webhook_permissions_check($request) {
        $options = get_option('convertybot_options', array());
        $auth_header = $request->get_header('authorization');
        
        if (!$auth_header) {
            return false;
        }
        
        $token = str_replace('Bearer ', '', $auth_header);
        return !empty($options['api_key']) && hash_equals($options['api_key'], $token);
    }
    
    /**
     * Start chat session
     */
    public function start_chat_session($request) {
        $params = $request->get_json_params();
        
        $database = ConvertyBot_Database::get_instance();
        
        $session_data = array(
            'user_email' => sanitize_email($params['user_email'] ?? ''),
            'user_ip' => $request->get_header('X-Forwarded-For') ?: ( isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '' ),
            'user_agent' => sanitize_text_field($request->get_header('User-Agent'))
        );
        
        if (is_user_logged_in()) {
            $session_data['user_id'] = get_current_user_id();
        }
        
        $session_id = $database->create_chat_session($session_data);
        
        if ($session_id) {
            return rest_ensure_response(array(
                'session_id' => $session_id,
                'status' => 'active'
            ));
        }
        
        return new WP_Error('session_creation_failed', 'Failed to create chat session', array('status' => 500));
    }
    
    /**
     * Send message
     */
    public function send_message($request) {
        $params = $request->get_json_params();
        
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $message = sanitize_textarea_field($params['message'] ?? '');
        $message_data = $params['message_data'] ?? null;
        
        if (empty($session_id) || empty($message)) {
            return new WP_Error('invalid_params', 'Session ID and message are required', array('status' => 400));
        }
        
        $database = ConvertyBot_Database::get_instance();
        
        // Save user message
        $result = $database->add_chat_message($session_id, 'user', $message, $message_data);
        
        if (!$result) {
            return new WP_Error('message_save_failed', 'Failed to save message', array('status' => 500));
        }
        
        // Forward to AI backend
        $ai_response = $this->forward_to_ai_backend($session_id, $message, $params);

        if (is_wp_error($ai_response)) {
            return $ai_response;
        }

        // ✅ FIX: Create WooCommerce coupons if returned by backend
        if (!empty($ai_response['data']['ai_response']['coupons'])) {
            $coupons = $ai_response['data']['ai_response']['coupons'];
            $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();

            foreach ($coupons as $coupon_data) {
                $wc_coupon_id = $coupon_manager->create_coupon_from_backend($coupon_data);
            }
        }

        // Save AI response
        $database->add_chat_message(
            $session_id,
            'bot',
            $ai_response['message'] ?? '',
            $ai_response['message_data'] ?? null,
            $ai_response['products'] ?? null
        );

        return rest_ensure_response($ai_response);
    }
    
    /**
     * Get chat history
     */
    public function get_chat_history($request) {
        global $wpdb;
        
        $session_id = $request['session_id'];
        $limit = intval($request->get_param('limit')) ?: 50;
        $offset = intval($request->get_param('offset')) ?: 0;
        
        $table = $wpdb->prefix . 'convertybot_chat_messages';
        
        $messages = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table 
                 WHERE session_id = %s 
                 ORDER BY timestamp DESC 
                 LIMIT %d OFFSET %d",
                $session_id,
                $limit,
                $offset
            )
        );
        
        return rest_ensure_response(array(
            'messages' => $messages,
            'total' => $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT COUNT(*) FROM $table WHERE session_id = %s",
                    $session_id
                )
            )
        ));
    }
    
    /**
     * Get products
     */
    public function get_products($request) {
        $per_page = intval($request->get_param('per_page')) ?: 20;
        $page = intval($request->get_param('page')) ?: 1;
        $category = $request->get_param('category');
        $featured = $request->get_param('featured');
        
        $args = array(
            'limit' => $per_page,
            'offset' => ($page - 1) * $per_page,
            'status' => 'publish',
            'orderby' => 'date',
            'order' => 'DESC'
        );
        
        if ($category) {
            $args['category'] = array($category);
        }
        
        if ($featured === 'true') {
            $args['featured'] = true;
        }
        
        $products = wc_get_products($args);
        $formatted_products = array();
        
        foreach ($products as $product) {
            $formatted_products[] = $this->format_product_data($product);
        }
        
        return rest_ensure_response(array(
            'products' => $formatted_products,
            'total' => wp_count_posts('product')->publish
        ));
    }
    
    /**
     * Get single product
     */
    public function get_product($request) {
        $product_id = intval($request['id']);
        $product = wc_get_product($product_id);
        
        if (!$product) {
            return new WP_Error('product_not_found', 'Product not found', array('status' => 404));
        }
        
        return rest_ensure_response($this->format_product_data($product));
    }
    
    /**
     * Search products
     */
    public function search_products($request) {
        $search = $request->get_param('search');
        $per_page = intval($request->get_param('per_page')) ?: 20;
        
        if (empty($search)) {
            return new WP_Error('missing_search', 'Search query is required', array('status' => 400));
        }
        
        $products = wc_get_products(array(
            'limit' => $per_page,
            'status' => 'publish',
            's' => $search
        ));
        
        $formatted_products = array();
        
        foreach ($products as $product) {
            $formatted_products[] = $this->format_product_data($product);
        }
        
        return rest_ensure_response($formatted_products);
    }
    
    /**
     * Track engagement
     */
    public function track_engagement($request) {
        $params = $request->get_json_params();
        
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $product_id = intval($params['product_id'] ?? 0);
        $engagement_data = $params['engagement_data'] ?? array();
        
        if (empty($session_id) || !$product_id) {
            return new WP_Error('invalid_params', 'Session ID and Product ID are required', array('status' => 400));
        }
        
        $database = ConvertyBot_Database::get_instance();
        $result = $database->update_user_engagement($session_id, $product_id, $engagement_data);
        
        if ($result !== false) {
            return rest_ensure_response(array('success' => true));
        }
        
        return new WP_Error('tracking_failed', 'Failed to track engagement', array('status' => 500));
    }
    
    /**
     * Generate coupon
     */
    public function generate_coupon($request) {
        $params = $request->get_json_params();
        
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $rule_id = intval($params['rule_id'] ?? 0);
        $coupon_data = $params['coupon_data'] ?? array();
        
        if (empty($session_id) || !$rule_id) {
            return new WP_Error('invalid_params', 'Session ID and Rule ID are required', array('status' => 400));
        }
        
        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        $coupon_code = $coupon_manager->generate_coupon($session_id, $rule_id, $coupon_data);
        
        if ($coupon_code) {
            return rest_ensure_response(array(
                'coupon_code' => $coupon_code,
                'success' => true
            ));
        }
        
        return new WP_Error('coupon_generation_failed', 'Failed to generate coupon', array('status' => 500));
    }
    
    /**
     * Validate coupon
     */
    public function validate_coupon($request) {
        $coupon_code = sanitize_text_field($request['code']);
        
        global $wpdb;
        $table = $wpdb->prefix . 'convertybot_generated_coupons';
        
        $coupon = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE coupon_code = %s AND status = 'active' AND expiry_date > NOW()",
                $coupon_code
            )
        );
        
        if ($coupon) {
            return rest_ensure_response(array(
                'valid' => true,
                'coupon' => $coupon
            ));
        }
        
        return rest_ensure_response(array(
            'valid' => false,
            'message' => 'Coupon is invalid or expired'
        ));
    }
    
    /**
     * Get dashboard stats
     */
    public function get_dashboard_stats($request) {
        global $wpdb;
        
        $analytics_table = $wpdb->prefix . 'convertybot_analytics';
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        // Get today's stats
        $today = gmdate('Y-m-d');
        $today_sessions = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM $sessions_table WHERE DATE(started_at) = %s",
                $today
            )
        );
        
        $active_sessions = $wpdb->get_var(
            "SELECT COUNT(*) FROM $sessions_table WHERE status = 'active'"
        );
        
        $recent_analytics = $wpdb->get_row(
            "SELECT * FROM $analytics_table ORDER BY date_recorded DESC LIMIT 1"
        );
        
        return rest_ensure_response(array(
            'today_sessions' => intval($today_sessions),
            'active_sessions' => intval($active_sessions),
            'total_conversions' => $recent_analytics ? intval($recent_analytics->total_conversions) : 0,
            'conversion_value' => $recent_analytics ? floatval($recent_analytics->conversion_value) : 0,
            'avg_rating' => $recent_analytics ? floatval($recent_analytics->avg_rating) : 0
        ));
    }
    
    /**
     * Get admin sessions
     */
    public function get_admin_sessions($request) {
        global $wpdb;
        
        $limit = intval($request->get_param('limit')) ?: 50;
        $offset = intval($request->get_param('offset')) ?: 0;
        $status = $request->get_param('status');
        
        $table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        $where = '1=1';
        $params = array();
        
        if ($status) {
            $where .= ' AND status = %s';
            $params[] = $status;
        }
        
        $params[] = $limit;
        $params[] = $offset;
        
        $sessions = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE $where ORDER BY started_at DESC LIMIT %d OFFSET %d",
                ...$params
            )
        );
        
        return rest_ensure_response(array(
            'sessions' => $sessions,
            'total' => $wpdb->get_var("SELECT COUNT(*) FROM $table WHERE $where")
        ));
    }
    
    /**
     * Webhook message handler
     */
    public function webhook_message($request) {
        $params = $request->get_json_params();
        
        $session_id = sanitize_text_field($params['session_id'] ?? '');
        $message = sanitize_textarea_field($params['message'] ?? '');
        $message_data = $params['message_data'] ?? null;
        $products = $params['products'] ?? null;
        
        if (empty($session_id) || empty($message)) {
            return new WP_Error('invalid_params', 'Session ID and message are required', array('status' => 400));
        }
        
        $database = ConvertyBot_Database::get_instance();
        
        // Save bot message
        $result = $database->add_chat_message($session_id, 'bot', $message, $message_data, $products);
        
        if ($result) {
            return rest_ensure_response(array('success' => true));
        }
        
        return new WP_Error('message_save_failed', 'Failed to save message', array('status' => 500));
    }
    
    /**
     * Forward message to AI backend
     */
    private function forward_to_ai_backend($session_id, $message, $context) {
        $options = get_option('convertybot_options', array());
        $api_url = convertybot()->get_api_url();
        
        if (empty($options['api_key'])) {
            return new WP_Error('api_not_configured', 'AI backend is not configured', array('status' => 500));
        }
        
        $api_data = array(
            'session_id' => $session_id,
            'message' => $message,
            'context' => array(
                'currentUrl' => $context['current_page']['url'] ?? home_url(),
                'user_data' => $context['user_data'] ?? array(),
                'storeUrl' => home_url(),
                'storeName' => get_bloginfo('name')
            )
        );
        
        // Get decrypted API key from plugin instance
        $plugin_instance = convertybot();
        $decrypted_api_key = $plugin_instance->decrypt_api_key($options['api_key']);
        
        $response = wp_remote_post($api_url . '/chat', array(
            'headers' => array(
                'X-API-Key' => $decrypted_api_key,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($api_data),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            return new WP_Error('api_request_failed', $response->get_error_message(), array('status' => 500));
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $response_body = json_decode(wp_remote_retrieve_body($response), true);
        
        if ($status_code !== 200) {
            return new WP_Error('api_error', 'AI backend returned error', array('status' => $status_code));
        }
        
        return $response_body;
    }
    
    /**
     * Format product data for API response
     */
    private function format_product_data($product) {
        $image_id = $product->get_image_id();
        $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'medium') : '';
        
        return array(
            'id' => $product->get_id(),
            'name' => $product->get_name(),
            'description' => $product->get_description(),
            'short_description' => $product->get_short_description(),
            'price' => $product->get_price(),
            'regular_price' => $product->get_regular_price(),
            'sale_price' => $product->get_sale_price(),
            'currency' => get_woocommerce_currency(),
            'price_html' => $product->get_price_html(),
            'image_url' => $image_url,
            'permalink' => get_permalink($product->get_id()),
            'sku' => $product->get_sku(),
            'stock_status' => $product->get_stock_status(),
            'in_stock' => $product->is_in_stock(),
            'categories' => $this->get_product_categories($product->get_id()),
            'tags' => $this->get_product_tags($product->get_id()),
            'rating' => array(
                'average' => $product->get_average_rating(),
                'count' => $product->get_review_count()
            )
        );
    }
    
    /**
     * Get product categories
     */
    private function get_product_categories($product_id) {
        $categories = get_the_terms($product_id, 'product_cat');
        if (!$categories) {
            return array();
        }
        
        $category_data = array();
        foreach ($categories as $category) {
            $category_data[] = array(
                'id' => $category->term_id,
                'name' => $category->name,
                'slug' => $category->slug
            );
        }
        
        return $category_data;
    }
    
    /**
     * Get product tags
     */
    private function get_product_tags($product_id) {
        $tags = get_the_terms($product_id, 'product_tag');
        if (!$tags) {
            return array();
        }
        
        $tag_data = array();
        foreach ($tags as $tag) {
            $tag_data[] = array(
                'id' => $tag->term_id,
                'name' => $tag->name,
                'slug' => $tag->slug
            );
        }
        
        return $tag_data;
    }

    /**
     * ✅ NEW: Store backend-generated coupon in WordPress DB
     * Called by backend after generating a coupon
     */
    public function store_backend_coupon($request) {
        global $wpdb;

        $params = $request->get_json_params();

        // Validate required fields
        $required_fields = ['coupon_code', 'session_id', 'rule_id', 'discount_type', 'discount_value', 'expiry_date'];
        foreach ($required_fields as $field) {
            if (empty($params[$field])) {
                return new WP_Error('missing_field', "Missing required field: {$field}", array('status' => 400));
            }
        }

        // ✅ FIX: Normalize coupon code to lowercase for consistency with WooCommerce
        $coupon_code = strtolower(sanitize_text_field($params['coupon_code']));
        $session_id = sanitize_text_field($params['session_id']);
        $rule_id = sanitize_text_field($params['rule_id']); // Can be string (MongoDB ID)
        $wc_coupon_id = isset($params['wc_coupon_id']) ? intval($params['wc_coupon_id']) : 0;

        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Check if coupon already exists (avoid duplicates)
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM $coupons_table WHERE coupon_code = %s",
                $coupon_code
            )
        );

        if ($exists) {
            // Update existing record
            $result = $wpdb->update(
                $coupons_table,
                array(
                    'wc_coupon_id' => $wc_coupon_id,
                    'discount_type' => sanitize_text_field($params['discount_type']),
                    'discount_value' => floatval($params['discount_value']),
                    'expiry_date' => sanitize_text_field($params['expiry_date']),
                    'usage_limit' => isset($params['usage_limit']) ? intval($params['usage_limit']) : 1,
                    'min_cart_amount' => isset($params['min_cart_amount']) ? floatval($params['min_cart_amount']) : 0
                ),
                array('coupon_code' => $coupon_code)
            );

            if ($result !== false) {
                return rest_ensure_response(array(
                    'success' => true,
                    'message' => 'Coupon updated successfully',
                    'coupon_code' => $coupon_code,
                    'id' => $exists
                ));
            }
        } else {
            // Insert new record
            $result = $wpdb->insert(
                $coupons_table,
                array(
                    'session_id' => $session_id,
                    'coupon_code' => $coupon_code,
                    'rule_id' => $rule_id,
                    'wc_coupon_id' => $wc_coupon_id,
                    'discount_type' => sanitize_text_field($params['discount_type']),
                    'discount_value' => floatval($params['discount_value']),
                    'min_cart_amount' => isset($params['min_cart_amount']) ? floatval($params['min_cart_amount']) : 0,
                    'expiry_date' => sanitize_text_field($params['expiry_date']),
                    'usage_limit' => isset($params['usage_limit']) ? intval($params['usage_limit']) : 1,
                    'status' => 'active',
                    'is_used' => 0,
                    'usage_count' => 0
                )
            );

            if ($result) {
                $coupon_id = $wpdb->insert_id;

                return rest_ensure_response(array(
                    'success' => true,
                    'message' => 'Coupon stored successfully',
                    'coupon_code' => $coupon_code,
                    'id' => $coupon_id
                ));
            }
        }

        // If we got here, something failed
        return new WP_Error('storage_failed', 'Failed to store coupon: ' . $wpdb->last_error, array('status' => 500));
    }
}