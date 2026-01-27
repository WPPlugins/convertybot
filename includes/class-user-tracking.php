<?php
/**
 * User Tracking class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_User_Tracking {
    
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
        // Only track if engagement tracking is enabled
        $options = get_option('convertybot_options', array());
        if (!isset($options['engagement_tracking']) || !$options['engagement_tracking']) {
            return;
        }
        
        // Enqueue tracking scripts on frontend
        add_action('wp_enqueue_scripts', array($this, 'enqueue_tracking_scripts'));
        
        // AJAX handlers for tracking
        add_action('wp_ajax_convertybot_track_page_view', array($this, 'ajax_track_page_view'));
        add_action('wp_ajax_nopriv_convertybot_track_page_view', array($this, 'ajax_track_page_view'));
        
        add_action('wp_ajax_convertybot_track_scroll', array($this, 'ajax_track_scroll'));
        add_action('wp_ajax_nopriv_convertybot_track_scroll', array($this, 'ajax_track_scroll'));
        
        add_action('wp_ajax_convertybot_track_click', array($this, 'ajax_track_click'));
        add_action('wp_ajax_nopriv_convertybot_track_click', array($this, 'ajax_track_click'));
        
        add_action('wp_ajax_convertybot_track_time', array($this, 'ajax_track_time'));
        add_action('wp_ajax_nopriv_convertybot_track_time', array($this, 'ajax_track_time'));
        
        // WooCommerce hooks
        add_action('woocommerce_add_to_cart', array($this, 'track_add_to_cart'), 10, 6);
        add_action('woocommerce_cart_item_removed', array($this, 'track_cart_removal'), 10, 2);
        add_action('woocommerce_checkout_order_processed', array($this, 'track_purchase'), 10, 3);
        
        // Hook into chatbot session events
        add_action('convertybot_session_started', array($this, 'init_session_tracking'), 10, 1);
        add_action('convertybot_session_ended', array($this, 'finalize_session_tracking'), 10, 1);
    }
    
    /**
     * Enqueue tracking scripts
     */
    public function enqueue_tracking_scripts() {
        // Only on WooCommerce pages or if chatbot is active
        if (!is_woocommerce() && !$this->should_load_tracking()) {
            return;
        }
        
        wp_enqueue_script(
            'convertybot-tracking',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/tracking.js',
            array('jquery'),
            CONVERTYBOT_VERSION,
            true
        );
        
        wp_localize_script('convertybot-tracking', 'convertyBotTracking', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('convertybot_tracking_nonce'),
            'currentPage' => array(
                'type' => $this->get_current_page_type(),
                'productId' => is_product() ? get_the_ID() : null,
                'categoryId' => is_product_category() ? get_queried_object_id() : null,
                'url' => get_permalink()
            ),
            'settings' => array(
                'trackScrollDepth' => true,
                'trackTimeOnPage' => true,
                'trackClicks' => true,
                'trackMouseMovement' => false,
                'sendInterval' => 10000, // Send data every 10 seconds
                'maxScrollDepth' => 100
            )
        ));
    }
    
    /**
     * Check if tracking should be loaded
     */
    private function should_load_tracking() {
        $options = get_option('convertybot_options', array());
        $show_on_pages = $options['show_on_pages'] ?? array('shop', 'product', 'cart');
        
        if (is_shop() && in_array('shop', $show_on_pages)) return true;
        if (is_product() && in_array('product', $show_on_pages)) return true;
        if (is_cart() && in_array('cart', $show_on_pages)) return true;
        if (is_checkout() && in_array('checkout', $show_on_pages)) return true;
        if (is_account_page() && in_array('account', $show_on_pages)) return true;
        if (is_front_page() && in_array('home', $show_on_pages)) return true;
        
        return false;
    }
    
    /**
     * Get current page type
     */
    private function get_current_page_type() {
        if (is_product()) return 'product';
        if (is_shop()) return 'shop';
        if (is_product_category()) return 'category';
        if (is_cart()) return 'cart';
        if (is_checkout()) return 'checkout';
        if (is_account_page()) return 'account';
        if (is_front_page()) return 'home';
        return 'page';
    }
    
    /**
     * Track page view
     */
    public function ajax_track_page_view() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_tracking_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $raw_page_data = isset($_POST['page_data']) ? wp_unslash($_POST['page_data']) : array();
        $page_data = is_array($raw_page_data) ? $raw_page_data : array();

        if (empty($session_id)) {
            wp_send_json_error(esc_html__('Session ID required', 'convertybot'));
        }
        
        $this->track_page_view($session_id, $page_data);
        
        wp_send_json_success('Page view tracked');
    }
    
    /**
     * Track scroll depth
     */
    public function ajax_track_scroll() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_tracking_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
        $scroll_percentage = isset($_POST['scroll_percentage']) ? min(100, intval($_POST['scroll_percentage'])) : 0;

        if (empty($session_id) || !$product_id) {
            wp_send_json_error(esc_html__('Session ID and Product ID required', 'convertybot'));
        }
        
        $this->update_engagement_data($session_id, $product_id, array(
            'scroll_percentage' => $scroll_percentage
        ));
        
        wp_send_json_success('Scroll tracked');
    }
    
    /**
     * Track click events
     */
    public function ajax_track_click() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_tracking_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
        $raw_click_data = isset($_POST['click_data']) ? wp_unslash($_POST['click_data']) : array();
        $click_data = is_array($raw_click_data) ? $raw_click_data : array();

        if (empty($session_id)) {
            wp_send_json_error(esc_html__('Session ID required', 'convertybot'));
        }
        
        $this->track_click_event($session_id, $product_id, $click_data);
        
        wp_send_json_success('Click tracked');
    }
    
    /**
     * Track time spent
     */
    public function ajax_track_time() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_tracking_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $product_id = isset($_POST['product_id']) ? intval($_POST['product_id']) : 0;
        $time_spent = isset($_POST['time_spent']) ? intval($_POST['time_spent']) : 0;

        if (empty($session_id)) {
            wp_send_json_error(esc_html__('Session ID required', 'convertybot'));
        }
        
        $this->track_time_spent($session_id, $product_id, $time_spent);
        
        wp_send_json_success('Time tracked');
    }
    
    /**
     * Track page view event
     */
    public function track_page_view($session_id, $page_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_page_views';
        
        // Create table if it doesn't exist
        $this->maybe_create_page_views_table();
        
        $data = array(
            'session_id' => $session_id,
            'page_url' => esc_url_raw($page_data['url'] ?? ''),
            'page_title' => sanitize_text_field($page_data['title'] ?? ''),
            'page_type' => sanitize_text_field($page_data['type'] ?? ''),
            'product_id' => intval($page_data['product_id'] ?? 0),
            'category_id' => intval($page_data['category_id'] ?? 0),
            'referrer' => esc_url_raw($page_data['referrer'] ?? ''),
            'user_agent' => sanitize_text_field($page_data['user_agent'] ?? ''),
            'screen_resolution' => sanitize_text_field($page_data['screen_resolution'] ?? ''),
            'viewport_size' => sanitize_text_field($page_data['viewport_size'] ?? ''),
            'timestamp' => current_time('mysql')
        );
        
        return $wpdb->insert($table, $data);
    }
    
    /**
     * Track click event
     */
    public function track_click_event($session_id, $product_id, $click_data) {
        // Update engagement data with click
        $this->update_engagement_data($session_id, $product_id, array(
            'clicks_count' => 1
        ));
        
        // Store detailed click data
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_click_events';
        
        // Create table if it doesn't exist
        $this->maybe_create_click_events_table();
        
        $data = array(
            'session_id' => $session_id,
            'product_id' => $product_id,
            'element_type' => sanitize_text_field($click_data['element_type'] ?? ''),
            'element_text' => sanitize_text_field($click_data['element_text'] ?? ''),
            'element_id' => sanitize_text_field($click_data['element_id'] ?? ''),
            'element_class' => sanitize_text_field($click_data['element_class'] ?? ''),
            'click_x' => intval($click_data['click_x'] ?? 0),
            'click_y' => intval($click_data['click_y'] ?? 0),
            'timestamp' => current_time('mysql')
        );
        
        return $wpdb->insert($table, $data);
    }
    
    /**
     * Track time spent
     */
    public function track_time_spent($session_id, $product_id, $time_spent) {
        $this->update_engagement_data($session_id, $product_id, array(
            'time_spent' => $time_spent
        ));
    }
    
    /**
     * Update engagement data
     */
    private function update_engagement_data($session_id, $product_id, $data) {
        if (!$product_id) {
            return false;
        }
        
        $database = ConvertyBot_Database::get_instance();
        return $database->update_user_engagement($session_id, $product_id, $data);
    }
    
    /**
     * Track add to cart
     */
    public function track_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
        $session_id = $this->get_current_session_id();
        
        if ($session_id) {
            $this->update_engagement_data($session_id, $product_id, array(
                'add_to_cart' => 1
            ));
            
            // Track event
            $this->track_ecommerce_event('add_to_cart', array(
                'product_id' => $product_id,
                'quantity' => $quantity,
                'variation_id' => $variation_id
            ));
        }
    }
    
    /**
     * Track cart removal
     */
    public function track_cart_removal($cart_item_key, $cart) {
        $session_id = $this->get_current_session_id();
        
        if ($session_id && isset($cart->cart_contents[$cart_item_key])) {
            $product_id = $cart->cart_contents[$cart_item_key]['product_id'];
            
            $this->track_ecommerce_event('remove_from_cart', array(
                'product_id' => $product_id
            ));
        }
    }
    
    /**
     * Track purchase
     */
    public function track_purchase($order_id, $posted_data, $order) {
        try {
            $session_id = $this->get_current_session_id();

            if (!$session_id) {
                return;
            }

            // Mark products as purchased in engagement data
            foreach ($order->get_items() as $item) {
                $product_id = $item->get_product_id();

                $this->update_engagement_data($session_id, $product_id, array(
                    'purchase' => 1
                ));
            }

            // Update session with conversion data
            global $wpdb;

            $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';

            $wpdb->update(
                $sessions_table,
                array(
                    'conversion_value' => $order->get_total(),
                    'status' => 'ended'
                ),
                array('session_id' => $session_id)
            );

            // Track conversion event
            $this->track_ecommerce_event('purchase', array(
                'order_id' => $order_id,
                'total' => $order->get_total(),
                'currency' => $order->get_currency(),
                'items' => $this->get_order_items_data($order)
            ));
        } catch (Exception $e) {
            error_log('ConvertyBot track_purchase error: ' . $e->getMessage());
        } catch (Error $e) {
            error_log('ConvertyBot track_purchase error: ' . $e->getMessage());
        }
    }

    /**
     * Track ecommerce event
     */
    private function track_ecommerce_event($event_type, $event_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_ecommerce_events';
        
        // Create table if it doesn't exist
        $this->maybe_create_ecommerce_events_table();
        
        $session_id = $this->get_current_session_id();
        
        $data = array(
            'session_id' => $session_id,
            'event_type' => sanitize_text_field($event_type),
            'event_data' => json_encode($event_data),
            'timestamp' => current_time('mysql')
        );
        
        return $wpdb->insert($table, $data);
    }
    
    /**
     * Get current session ID
     */
    private function get_current_session_id() {
        // Try to get from cookie/session storage
        if (isset($_COOKIE['convertybot_session_id'])) {
            return sanitize_text_field($_COOKIE['convertybot_session_id']);
        }
        
        // Try to get from POST data (AJAX requests)
        if (isset($_POST['session_id'])) {
            return sanitize_text_field($_POST['session_id']);
        }
        
        return null;
    }
    
    /**
     * Initialize session tracking
     */
    public function init_session_tracking($session_id) {
        // Set cookie for session tracking
        setcookie('convertybot_session_id', $session_id, time() + (24 * 60 * 60), '/');
        
        // Initialize tracking data
        $this->track_session_start($session_id);
    }
    
    /**
     * Finalize session tracking
     */
    public function finalize_session_tracking($session_id) {
        // Clear cookie
        setcookie('convertybot_session_id', '', time() - 3600, '/');
        
        // Track session end
        $this->track_session_end($session_id);
    }
    
    /**
     * Track session start
     */
    private function track_session_start($session_id) {
        // Record initial session data
        $this->track_page_view($session_id, array(
            'url' => isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '',
            'title' => get_the_title(),
            'type' => $this->get_current_page_type(),
            'product_id' => is_product() ? get_the_ID() : null,
            'referrer' => isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : ''
        ));
    }
    
    /**
     * Track session end
     */
    private function track_session_end($session_id) {
        // Calculate total session duration and update analytics
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        $session = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $sessions_table WHERE session_id = %s",
                $session_id
            )
        );
        
        if ($session && !$session->ended_at) {
            $wpdb->update(
                $sessions_table,
                array(
                    'ended_at' => current_time('mysql'),
                    'status' => 'ended'
                ),
                array('session_id' => $session_id)
            );
        }
    }
    
    /**
     * Get order items data
     */
    private function get_order_items_data($order) {
        $items = array();
        
        foreach ($order->get_items() as $item) {
            $product = $item->get_product();
            
            $items[] = array(
                'product_id' => $item->get_product_id(),
                'name' => $item->get_name(),
                'quantity' => $item->get_quantity(),
                'price' => $item->get_total(),
                'sku' => $product ? $product->get_sku() : ''
            );
        }
        
        return $items;
    }
    
    /**
     * Maybe create page views table
     */
    private function maybe_create_page_views_table() {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_page_views';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) {
            $charset_collate = $wpdb->get_charset_collate();
            
            $sql = "CREATE TABLE $table (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                session_id varchar(255) NOT NULL,
                page_url text NOT NULL,
                page_title varchar(255) DEFAULT NULL,
                page_type varchar(50) DEFAULT NULL,
                product_id bigint(20) DEFAULT NULL,
                category_id bigint(20) DEFAULT NULL,
                referrer text DEFAULT NULL,
                user_agent text DEFAULT NULL,
                screen_resolution varchar(20) DEFAULT NULL,
                viewport_size varchar(20) DEFAULT NULL,
                timestamp datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY session_id (session_id),
                KEY product_id (product_id),
                KEY timestamp (timestamp)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }
    }
    
    /**
     * Maybe create click events table
     */
    private function maybe_create_click_events_table() {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_click_events';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) {
            $charset_collate = $wpdb->get_charset_collate();
            
            $sql = "CREATE TABLE $table (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                session_id varchar(255) NOT NULL,
                product_id bigint(20) DEFAULT NULL,
                element_type varchar(50) DEFAULT NULL,
                element_text varchar(255) DEFAULT NULL,
                element_id varchar(100) DEFAULT NULL,
                element_class varchar(255) DEFAULT NULL,
                click_x int(11) DEFAULT NULL,
                click_y int(11) DEFAULT NULL,
                timestamp datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY session_id (session_id),
                KEY product_id (product_id),
                KEY timestamp (timestamp)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }
    }
    
    /**
     * Maybe create ecommerce events table
     */
    private function maybe_create_ecommerce_events_table() {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_ecommerce_events';
        
        if ($wpdb->get_var("SHOW TABLES LIKE '$table'") != $table) {
            $charset_collate = $wpdb->get_charset_collate();
            
            $sql = "CREATE TABLE $table (
                id bigint(20) NOT NULL AUTO_INCREMENT,
                session_id varchar(255) NOT NULL,
                event_type varchar(50) NOT NULL,
                event_data longtext DEFAULT NULL,
                timestamp datetime DEFAULT CURRENT_TIMESTAMP,
                PRIMARY KEY (id),
                KEY session_id (session_id),
                KEY event_type (event_type),
                KEY timestamp (timestamp)
            ) $charset_collate;";
            
            require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
            dbDelta($sql);
        }
    }
    
    /**
     * Get user engagement summary
     */
    public function get_user_engagement_summary($session_id) {
        global $wpdb;
        
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $page_views_table = $wpdb->prefix . 'convertybot_page_views';
        $click_events_table = $wpdb->prefix . 'convertybot_click_events';
        
        $summary = array();
        
        // Get engagement metrics
        $engagement_data = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $engagement_table WHERE session_id = %s",
                $session_id
            )
        );
        
        // Get page views
        $page_views = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $page_views_table WHERE session_id = %s ORDER BY timestamp",
                $session_id
            )
        );
        
        // Get click events
        $click_events = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $click_events_table WHERE session_id = %s ORDER BY timestamp",
                $session_id
            )
        );
        
        return array(
            'engagement_data' => $engagement_data,
            'page_views' => $page_views,
            'click_events' => $click_events,
            'summary_stats' => $this->calculate_summary_stats($engagement_data, $page_views, $click_events)
        );
    }
    
    /**
     * Calculate summary statistics
     */
    private function calculate_summary_stats($engagement_data, $page_views, $click_events) {
        $stats = array(
            'total_products_viewed' => count($engagement_data),
            'total_page_views' => count($page_views),
            'total_clicks' => count($click_events),
            'total_time_spent' => array_sum(array_column($engagement_data, 'time_spent')),
            'avg_scroll_depth' => 0,
            'products_added_to_cart' => 0,
            'products_purchased' => 0
        );
        
        if (!empty($engagement_data)) {
            $stats['avg_scroll_depth'] = array_sum(array_column($engagement_data, 'scroll_percentage')) / count($engagement_data);
            $stats['products_added_to_cart'] = count(array_filter($engagement_data, function($item) {
                return $item->add_to_cart == 1;
            }));
            $stats['products_purchased'] = count(array_filter($engagement_data, function($item) {
                return $item->purchase == 1;
            }));
        }
        
        return $stats;
    }
}