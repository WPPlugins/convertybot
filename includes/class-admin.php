<?php
/**
 * Admin interface class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Admin {
    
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
        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_scripts'));
        add_action('admin_notices', array($this, 'show_subscription_notices'));
        add_action('wp_ajax_convertybot_test_connection', array($this, 'ajax_test_connection'));
        add_action('wp_ajax_convertybot_export_products', array($this, 'ajax_export_products'));
        add_action('wp_ajax_convertybot_save_settings', array($this, 'ajax_save_settings'));
        
        // Conversation AJAX handlers
        add_action('wp_ajax_convertybot_load_conversations', array($this, 'ajax_load_conversations'));
        add_action('wp_ajax_convertybot_load_conversation', array($this, 'ajax_load_conversation'));
        add_action('wp_ajax_convertybot_export_conversations', array($this, 'ajax_export_conversations'));
        add_action('wp_ajax_convertybot_save_note', array($this, 'ajax_save_note'));
        add_action('wp_ajax_convertybot_save_tags', array($this, 'ajax_save_tags'));
        add_action('wp_ajax_convertybot_get_conversation_tags', array($this, 'ajax_get_conversation_tags'));
        add_action('wp_ajax_convertybot_delete_conversations', array($this, 'ajax_delete_conversations'));
        add_action('wp_ajax_convertybot_update_conversation_status', array($this, 'ajax_update_conversation_status'));
        add_action('wp_ajax_convertybot_add_conversation_tag', array($this, 'ajax_add_conversation_tag'));
        
        // Subscription/Payment AJAX handlers
        add_action('wp_ajax_convertybot_create_checkout', array($this, 'ajax_create_checkout'));
        add_action('wp_ajax_convertybot_customer_portal', array($this, 'ajax_customer_portal'));

        // Coupon AJAX handlers
        add_action('wp_ajax_convertybot_toggle_coupon_rule', array($this, 'ajax_toggle_coupon_rule'));
        add_action('wp_ajax_convertybot_create_coupon_rule', array($this, 'ajax_create_coupon_rule'));
        add_action('wp_ajax_convertybot_update_coupon_rule', array($this, 'ajax_update_coupon_rule'));
        add_action('wp_ajax_convertybot_get_coupon_rule', array($this, 'ajax_get_coupon_rule'));
        add_action('wp_ajax_convertybot_delete_coupon_rule', array($this, 'ajax_delete_coupon_rule'));
        add_action('wp_ajax_convertybot_search_products', array($this, 'ajax_search_products'));
        add_action('wp_ajax_convertybot_search_categories', array($this, 'ajax_search_categories'));
        
        // Analytics AJAX handlers
        add_action('wp_ajax_convertybot_refresh_analytics', array($this, 'ajax_refresh_analytics'));
        add_action('wp_ajax_convertybot_export_analytics', array($this, 'ajax_export_analytics'));
        add_action('wp_ajax_convertybot_get_analytics_data', array($this, 'ajax_get_analytics_data'));

        // Visitor Journeys AJAX handlers
        add_action('wp_ajax_convertybot_get_engagement_overview', array($this, 'ajax_get_engagement_overview'));
        add_action('wp_ajax_convertybot_get_engagement_sessions', array($this, 'ajax_get_engagement_sessions'));
        add_action('wp_ajax_convertybot_get_session_journey', array($this, 'ajax_get_session_journey'));

        // ✅ NEW: User info AJAX handler for conversation details
        add_action('wp_ajax_convertybot_get_wp_user_info', array($this, 'ajax_get_wp_user_info'));

        // Re-register shop with backend (for when API key or URL changes)
        add_action('wp_ajax_convertybot_register_shop', array($this, 'ajax_register_shop'));
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('ConvertyBot', 'convertybot'),
            __('AI Chatbot', 'convertybot'),
            'manage_options',
            'convertybot',
            array($this, 'admin_page'),
            'dashicons-format-chat',
            30
        );
        
        add_submenu_page(
            'convertybot',
            __('Setup Wizard', 'convertybot'),
            __('Setup', 'convertybot'),
            'manage_options',
            'convertybot-setup',
            array($this, 'setup_wizard_page')
        );
        
        add_submenu_page(
            'convertybot',
            __('Configuration', 'convertybot'),
            __('Configuration', 'convertybot'),
            'manage_options',
            'convertybot-config',
            array($this, 'config_page')
        );
        
        add_submenu_page(
            'convertybot',
            __('Analytics', 'convertybot'),
            __('Analytics', 'convertybot'),
            'manage_options',
            'convertybot-analytics',
            array($this, 'analytics_page')
        );
        
        add_submenu_page(
            'convertybot',
            __('Coupon Rules', 'convertybot'),
            __('Coupon Rules', 'convertybot'),
            'manage_options',
            'convertybot-coupons',
            array($this, 'coupons_page')
        );
        
        add_submenu_page(
            'convertybot',
            __('Conversations', 'convertybot'),
            __('Conversations', 'convertybot'),
            'manage_options',
            'convertybot-conversations',
            array($this, 'conversations_page')
        );

        add_submenu_page(
            'convertybot',
            __('Visitor Journeys', 'convertybot'),
            __('Visitor Journeys', 'convertybot'),
            'manage_options',
            'convertybot-visitor-journeys',
            array($this, 'visitor_journeys_page')
        );

        add_submenu_page(
            'convertybot',
            __('Subscription & API', 'convertybot'),
            __('Subscription', 'convertybot'),
            'manage_options',
            'convertybot-subscription',
            array($this, 'subscription_page')
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('convertybot_options', 'convertybot_options', array(
            'type' => 'array',
            'sanitize_callback' => array($this, 'sanitize_options'),
            'default' => array(),
        ));
    }

    /**
     * Sanitize plugin options
     *
     * @param array $options The options to sanitize.
     * @return array Sanitized options.
     */
    public function sanitize_options($options) {
        if (!is_array($options)) {
            return array();
        }

        $sanitized = array();

        // Boolean options
        $boolean_keys = array(
            'chatbot_enabled', 'auto_open', 'engagement_tracking', 'show_cookie_consent',
            'sound_enabled', 'show_timestamps', 'show_typing_indicator', 'conversation_persistence',
            'emoji_reactions', 'show_online_status', 'response_suggestions'
        );

        foreach ($boolean_keys as $key) {
            if (isset($options[$key])) {
                $sanitized[$key] = (bool) $options[$key];
            }
        }

        // Text options
        $text_keys = array(
            'chatbot_name', 'chatbot_gender', 'chatbot_persona', 'typing_speed',
            'theme_mode', 'button_text'
        );

        foreach ($text_keys as $key) {
            if (isset($options[$key])) {
                $sanitized[$key] = sanitize_text_field(wp_unslash($options[$key]));
            }
        }

        // Textarea options
        $textarea_keys = array('welcome_message', 'header_text');

        foreach ($textarea_keys as $key) {
            if (isset($options[$key])) {
                $sanitized[$key] = sanitize_textarea_field(wp_unslash($options[$key]));
            }
        }

        // Color options
        $color_keys = array('background_color', 'secondary_color', 'accent_color');

        foreach ($color_keys as $key) {
            if (isset($options[$key])) {
                $sanitized[$key] = sanitize_hex_color(wp_unslash($options[$key]));
            }
        }

        // Integer options
        $int_keys = array('response_delay', 'max_suggestions', 'session_timeout', 'engagement_level');

        foreach ($int_keys as $key) {
            if (isset($options[$key])) {
                $sanitized[$key] = absint($options[$key]);
            }
        }

        // Float options
        if (isset($options['sound_volume'])) {
            $sanitized['sound_volume'] = floatval($options['sound_volume']);
            $sanitized['sound_volume'] = max(0, min(1, $sanitized['sound_volume']));
        }

        // Array options
        if (isset($options['show_on_pages']) && is_array($options['show_on_pages'])) {
            $sanitized['show_on_pages'] = array_map('sanitize_text_field', $options['show_on_pages']);
        }

        // API key (sensitive - sanitize but preserve)
        if (isset($options['api_key'])) {
            $sanitized['api_key'] = sanitize_text_field(wp_unslash($options['api_key']));
        }

        // Preserve any non-whitelisted keys from the incoming data (e.g. api_url,
        // shop_id, subscription_status, etc.) so they aren't silently dropped.
        foreach ($options as $key => $value) {
            if (!isset($sanitized[$key])) {
                $sanitized[$key] = $value;
            }
        }

        return $sanitized;
    }

    /**
     * Enqueue admin scripts
     */
    public function enqueue_admin_scripts($hook) {
        if (strpos($hook, 'convertybot') !== false) {
            wp_enqueue_script('convertybot-admin-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin.js', array('jquery'), CONVERTYBOT_VERSION, true);
            wp_enqueue_style('convertybot-admin-css', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin.css', array(), CONVERTYBOT_VERSION);
            
            // Localize script
            wp_localize_script('convertybot-admin-js', 'convertyBotAdmin', array(
                'ajaxurl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('convertybot_admin_nonce'),
                'setupUrl' => admin_url('admin.php?page=convertybot-setup'),
                'noSelectionText' => __('No items selected', 'convertybot'),
                'allCategoriesText' => __('All Categories', 'convertybot'),
                'loadingProductsText' => __('Loading products...', 'convertybot'),
                'loadingCategoriesText' => __('Loading categories...', 'convertybot'),
                'errorLoadingText' => __('Error loading data', 'convertybot'),
                'addCouponRuleText' => __('Add Coupon Rule', 'convertybot'),
                'editCouponRuleText' => __('Edit Coupon Rule', 'convertybot'),
                'confirmDeleteRuleText' => __('Are you sure you want to delete this rule?', 'convertybot'),
                'strings' => array(
                    'testing_connection' => __('Testing connection...', 'convertybot'),
                    'press_enter_to_expand' => __('Press Enter to expand', 'convertybot'),
                    'connection_success' => __('Connection successful!', 'convertybot'),
                    'connection_failed' => __('Connection failed. Please check your settings.', 'convertybot'),
                    'exporting_products' => __('Exporting products...', 'convertybot'),
                    'export_complete' => __('Products exported successfully!', 'convertybot'),
                    'export_failed' => __('Export failed. Please try again.', 'convertybot'),
                    'settings_saved' => __('Settings saved successfully!', 'convertybot')
                )
            ));
            
            // Enqueue Chart.js and redesigned analytics assets
            if ($hook === 'ai-chatbot_page_convertybot-analytics') {
                wp_enqueue_script('chart-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/vendor/chart.min.js', array(), '3.9.1', true);
                
                // Enqueue redesigned analytics CSS only (JS causes tracking errors on admin pages)
                wp_enqueue_style('convertybot-analytics-redesigned-css', CONVERTYBOT_PLUGIN_URL . 'assets/css/analytics-redesigned.css', array(), CONVERTYBOT_VERSION);
                // DISABLED: Inline JavaScript in template handles initialization to prevent duplicate chart creation
                // wp_enqueue_script('convertybot-analytics-redesigned-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/analytics-redesigned.js', array('jquery', 'chart-js'), CONVERTYBOT_VERSION, true);

                // DISABLED: analytics-enhanced.js is for frontend tracking only, causes 400 errors on admin pages
                // wp_enqueue_script('convertybot-analytics-enhanced-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/analytics-enhanced.js', array('jquery', 'chart-js'), CONVERTYBOT_VERSION, true);

                // DISABLED: Localization no longer needed since analytics-enhanced.js is disabled
                /*
                wp_localize_script('convertybot-analytics-enhanced-js', 'convertyBotAnalytics', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('convertybot_analytics_nonce'),
                    'strings' => array(
                        'loading_chart' => __('Loading chart data...', 'convertybot'),
                        'error_loading_data' => __('Error loading data. Please try again.', 'convertybot'),
                        'no_data_available' => __('No data available for the selected period.', 'convertybot'),
                        'export_success' => __('Export completed successfully!', 'convertybot'),
                        'export_error' => __('Export failed. Please try again.', 'convertybot')
                    )
                ));
                */
            }
            
            // Enqueue conversation scripts
            if ($hook === 'ai-chatbot_page_convertybot-conversations') {
                // Add handlebars.js for templating first
                wp_enqueue_script('handlebars', CONVERTYBOT_PLUGIN_URL . 'assets/js/vendor/handlebars.min.js', array(), '4.7.7', true);

                wp_enqueue_script('convertybot-conversations-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-conversations.js', array('jquery', 'wp-util', 'handlebars'), CONVERTYBOT_VERSION, true);
                wp_enqueue_style('convertybot-conversations-css', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-conversations.css', array(), CONVERTYBOT_VERSION);

                // Get the main plugin instance and API URL safely
                $plugin_instance = convertybot();
                $api_url = '';
                if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
                    $api_url = $plugin_instance->get_api_url();
                }

                // Note: Configuration is now defined directly in the template for better timing
            }

            // Enqueue visitor journeys scripts
            if ($hook === 'ai-chatbot_page_convertybot-visitor-journeys') {
                // Enqueue Chart.js for visualizations
                wp_enqueue_script('chart-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/vendor/chart.min.js', array(), '3.9.1', true);

                // Enqueue visitor journeys CSS and JS
                wp_enqueue_style('convertybot-visitor-journeys-css', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-visitor-journeys.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-visitor-journeys-js', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-visitor-journeys.js', array('jquery', 'chart-js'), CONVERTYBOT_VERSION, true);

                // Get the main plugin instance and API URL
                $plugin_instance = convertybot();
                $api_url = '';
                $api_key = '';

                if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
                    $api_url = $plugin_instance->get_api_url();
                }

                // Get plugin options for API key (decrypt it first)
                if ($plugin_instance && method_exists($plugin_instance, 'get_options')) {
                    // Use the plugin's get_options() method which automatically decrypts the API key
                    $plugin_options = $plugin_instance->get_options();
                    $api_key = isset($plugin_options['api_key']) ? $plugin_options['api_key'] : '';
                } else {
                    // Fallback: get directly from options (may be encrypted)
                    $options = get_option('convertybot_options', array());
                    $api_key = isset($options['api_key']) ? $options['api_key'] : '';

                    // Try to decrypt if it looks encrypted
                    if ($plugin_instance && method_exists($plugin_instance, 'decrypt_api_key')) {
                        $api_key = $plugin_instance->decrypt_api_key($api_key);
                    }
                }

                // Localize script with API configuration
                wp_localize_script('convertybot-visitor-journeys-js', 'convertyBotVisitorJourneys', array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce' => wp_create_nonce('convertybot_admin_nonce'),
                    'apiUrl' => $api_url,
                    'apiKey' => $api_key,
                    'shopDomain' => wp_parse_url(get_site_url(), PHP_URL_HOST),
                    'strings' => array(
                        'loading_sessions' => __('Loading sessions...', 'convertybot'),
                        'loading_journey' => __('Loading journey details...', 'convertybot'),
                        'error_loading_data' => __('Error loading data. Please try again.', 'convertybot'),
                        'no_sessions_found' => __('No sessions found for the selected criteria.', 'convertybot'),
                        'session_details' => __('Session Details', 'convertybot'),
                        'export_success' => __('Export completed successfully!', 'convertybot'),
                        'export_error' => __('Export failed. Please try again.', 'convertybot')
                    )
                ));
            }

            // Enqueue subscription page styles and scripts
            if ($hook === 'ai-chatbot_page_convertybot-subscription') {
                wp_enqueue_style('convertybot-admin-subscription', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-subscription.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-admin-subscription', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-subscription.js', array('jquery'), CONVERTYBOT_VERSION, true);
            }

            // Enqueue coupons page styles and scripts
            if ($hook === 'ai-chatbot_page_convertybot-coupons') {
                wp_enqueue_style('convertybot-admin-coupons', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-coupons.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-admin-coupons', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-coupons.js', array('jquery', 'convertybot-admin-js'), CONVERTYBOT_VERSION, true);
            }

            // Enqueue analytics page styles and scripts
            if ($hook === 'ai-chatbot_page_convertybot-analytics') {
                wp_enqueue_style('convertybot-admin-analytics', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-analytics.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-admin-analytics-dashboard', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-analytics-dashboard.js', array('jquery', 'chart-js'), CONVERTYBOT_VERSION, true);
            }

            // Enqueue configuration page styles and scripts
            if ($hook === 'ai-chatbot_page_convertybot-config') {
                wp_enqueue_style('convertybot-admin-configuration', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-configuration.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-admin-configuration', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-configuration.js', array('jquery'), CONVERTYBOT_VERSION, true);
            }

            // Enqueue main page scripts
            if ($hook === 'toplevel_page_convertybot') {
                wp_enqueue_script('convertybot-admin-main', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-main.js', array('jquery'), CONVERTYBOT_VERSION, true);
                wp_localize_script('convertybot-admin-main', 'convertyBotMain', array(
                    'refreshingText' => __('Refreshing...', 'convertybot')
                ));
            }

            // Enqueue setup wizard scripts
            if ($hook === 'ai-chatbot_page_convertybot-setup') {
                wp_enqueue_script('convertybot-admin-setup-wizard', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-setup-wizard.js', array('jquery'), CONVERTYBOT_VERSION, true);
            }

        }
    }

    /**
     * Main admin page
     */
    public function admin_page() {
        $options = get_option('convertybot_options', array());
        
        if (!$options['setup_completed']) {
            wp_safe_redirect(admin_url('admin.php?page=convertybot-setup'));
            exit;
        }
        
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/main.php';
    }
    
    /**
     * Setup wizard page
     */
    public function setup_wizard_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/setup-wizard.php';
    }
    
    /**
     * Configuration page
     */
    public function config_page() {
        // Check if debug mode is requested
        if (isset($_GET['debug']) && sanitize_text_field(wp_unslash($_GET['debug'])) === '1') {
            include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/configuration-debug.php';
        } else {
            // Check if template file exists
            $template_file = CONVERTYBOT_PLUGIN_PATH . 'templates/admin/configuration.php';
            if (file_exists($template_file)) {
                include $template_file;
            } else {
                echo '<div class="wrap"><h1>Configuration Error</h1>';
                echo '<div class="notice notice-error"><p>Configuration template file not found: ' . esc_html($template_file) . '</p></div>';
                echo '</div>';
            }
        }
    }
    
    /**
     * Analytics page
     */
    public function analytics_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/analytics.php';
    }
    
    /**
     * Coupons page
     */
    public function coupons_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/coupons.php';
    }
    
    /**
     * Conversations page
     */
    public function conversations_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/conversations.php';
    }

    /**
     * Visitor Journeys page
     */
    public function visitor_journeys_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/visitor-journeys.php';
    }

    /**
     * Subscription & API page
     */
    public function subscription_page() {
        include CONVERTYBOT_PLUGIN_PATH . 'templates/admin/subscription.php';
    }

    /**
     * AJAX: Test API connection
     */
    public function ajax_test_connection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }
        
        $api_key = isset($_POST['api_key']) ? sanitize_text_field(wp_unslash($_POST['api_key'])) : '';
        $plugin_instance = convertybot();
        $api_url = '';
        if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
            $api_url = $plugin_instance->get_api_url();
        }
        
        if (empty($api_key)) {
            wp_send_json_error(esc_html__('API Key is required.', 'convertybot'));
        }
        
        $response = wp_remote_get($api_url . '/health', array(
            'headers' => array(
                'X-API-Key' => $api_key,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        
        if ($status_code === 200) {
            // Health check passed — also attempt registration to ensure shop is synced
            if ($plugin_instance && method_exists($plugin_instance, 'register_shop')) {
                $plugin_instance->register_shop();
            }
            wp_send_json_success(esc_html__('Connection successful! Shop registered.', 'convertybot'));
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Connection failed with status code: %1$d', 'convertybot'), $status_code));
        }
    }
    
    /**
     * AJAX: Register (or re-register) shop with backend
     */
    public function ajax_register_shop() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_send_json_error(esc_html__('Security check failed.', 'convertybot'));
        }

        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin not initialized.', 'convertybot'));
        }

        // Use the public register_shop() method which does a blocking request
        $result = $plugin_instance->register_shop();

        if ($result) {
            wp_send_json_success(esc_html__('Shop registered successfully with backend!', 'convertybot'));
        } else {
            wp_send_json_error(esc_html__('Registration failed. Check that the backend is reachable and try again.', 'convertybot'));
        }
    }

    /**
     * AJAX: Export products to backend
     */
    public function ajax_export_products() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }
        
        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        // Get products in batches of 500
        $batch_size = 500;
        $offset = isset($_POST['offset']) ? intval($_POST['offset']) : 0;
        
        $products = wc_get_products(array(
            'limit' => $batch_size,
            'offset' => $offset,
            'status' => 'publish',
            'orderby' => 'id',
            'order' => 'ASC'
        ));
        
        if (empty($products)) {
            // Mark export as complete
            $options['setup_completed'] = true;
            update_option('convertybot_options', $options);

            wp_send_json_success(array(
                'message' => esc_html__('Product export completed!', 'convertybot'),
                'completed' => true
            ));
        }
        
        $export_data = array();
        
        foreach ($products as $product) {
            $product_data = array(
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'description' => $product->get_description(),
                'short_description' => $product->get_short_description(),
                'sku' => $product->get_sku(),
                'price' => $product->get_price(),
                'regular_price' => $product->get_regular_price(),
                'sale_price' => $product->get_sale_price(),
                'categories' => array(),
                'tags' => array(),
                'attributes' => array(),
                'images' => array(),
                'reviews' => array(),
                'stock_status' => $product->get_stock_status(),
                'stock_quantity' => $product->get_stock_quantity(),
                'permalink' => get_permalink($product->get_id())
            );
            
            // Get categories
            $categories = get_the_terms($product->get_id(), 'product_cat');
            if ($categories) {
                foreach ($categories as $category) {
                    $product_data['categories'][] = array(
                        'id' => $category->term_id,
                        'name' => $category->name,
                        'slug' => $category->slug
                    );
                }
            }
            
            // Get tags
            $tags = get_the_terms($product->get_id(), 'product_tag');
            if ($tags) {
                foreach ($tags as $tag) {
                    $product_data['tags'][] = array(
                        'id' => $tag->term_id,
                        'name' => $tag->name,
                        'slug' => $tag->slug
                    );
                }
            }
            
            // Get attributes
            $attributes = $product->get_attributes();
            foreach ($attributes as $attribute) {
                $product_data['attributes'][] = array(
                    'name' => $attribute->get_name(),
                    'options' => $attribute->get_options(),
                    'visible' => $attribute->get_visible(),
                    'variation' => $attribute->get_variation()
                );
            }
            
            // Get images
            $image_ids = $product->get_gallery_image_ids();
            array_unshift($image_ids, $product->get_image_id());
            
            foreach ($image_ids as $image_id) {
                if ($image_id) {
                    $product_data['images'][] = array(
                        'id' => $image_id,
                        'url' => wp_get_attachment_url($image_id),
                        'alt' => get_post_meta($image_id, '_wp_attachment_image_alt', true)
                    );
                }
            }
            
            // Get reviews
            $reviews = get_comments(array(
                'post_id' => $product->get_id(),
                'comment_type' => 'review',
                'comment_approved' => 1,
                'number' => 50
            ));
            
            foreach ($reviews as $review) {
                $rating = get_comment_meta($review->comment_ID, 'rating', true);
                $product_data['reviews'][] = array(
                    'id' => $review->comment_ID,
                    'author' => $review->comment_author,
                    'content' => $review->comment_content,
                    'rating' => $rating ? intval($rating) : 0,
                    'date' => $review->comment_date
                );
            }
            
            $export_data[] = $product_data;
        }
        
        // Compress and base64 encode data
        $compressed_data = base64_encode(gzcompress(json_encode($export_data), 9));
        
        // Send to backend API
        $response = wp_remote_post($api_url . '/products/import', array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode(array(
                'products' => $compressed_data,
                'compressed' => true
            )),
            'timeout' => 120
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        
        if ($status_code === 200) {
            $next_offset = $offset + $batch_size;
            $total_products = wp_count_posts('product')->publish;
            $progress = min(100, round(($next_offset / $total_products) * 100));

            wp_send_json_success(array(
                /* translators: %d: number of products exported */
                'message' => sprintf(esc_html__('Exported %1$d products...', 'convertybot'), count($export_data)),
                'offset' => $next_offset,
                'progress' => $progress,
                'completed' => false
            ));
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Export failed with status code: %1$d', 'convertybot'), $status_code));
        }
    }
    
    /**
     * AJAX: Load conversations with filtering and pagination
     */
    public function ajax_load_conversations() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }
        
        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        // Get filter parameters
        $page = max(1, intval($_POST['page'] ?? 1));
        $per_page = max(1, min(100, intval($_POST['per_page'] ?? 20)));
        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $status = sanitize_text_field(wp_unslash($_POST['status'] ?? ''));
        $date_from = sanitize_text_field(wp_unslash($_POST['date_from'] ?? ''));
        $date_to = sanitize_text_field(wp_unslash($_POST['date_to'] ?? ''));
        $sort = sanitize_text_field(wp_unslash($_POST['sort'] ?? 'date_desc'));
        
        // Build API request - use correct backend endpoint and parameter names
        $query_params = array(
            'page' => $page,
            'limit' => $per_page, // Backend expects 'limit', not 'per_page'
            'search' => $search,
            'status' => $status,
            'dateFrom' => $date_from,
            'dateTo' => $date_to,
            'sort' => $sort
        );
        
        $query_string = http_build_query(array_filter($query_params, function($value) {
            return $value !== '' && $value !== null;
        }));
        $url = $api_url . '/wp-admin/conversations?' . $query_string;
        
        $response = wp_remote_get($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30,
            'sslverify' => false // Disable SSL verification for self-signed certificates
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code === 200) {
            $response_data = json_decode($body, true);
            
            if ($response_data && isset($response_data['success']) && $response_data['success']) {
                // Transform backend response to expected format
                $conversations = array();
                if (isset($response_data['data']['conversations'])) {
                    foreach ($response_data['data']['conversations'] as $conversation) {
                        // CRITICAL FIX: Ensure status is always a string
                        $status_raw = $conversation['status'] ?? 'active';
                        $status = is_array($status_raw) ? ($status_raw['type'] ?? $status_raw['value'] ?? 'active') : strval($status_raw);

                        // Pre-compute statusLabel in PHP
                        $status_labels = array(
                            'active' => __('Active', 'convertybot'),
                            'ended' => __('Ended', 'convertybot'),
                            'abandoned' => __('Abandoned', 'convertybot'),
                            'transferred' => __('Transferred', 'convertybot'),
                            'issues' => __('Issues', 'convertybot')
                        );
                        $statusLabel = isset($status_labels[$status]) ? $status_labels[$status] : ucfirst($status);

                        // Pre-compute timeAgo in PHP
                        $startedAt = $conversation['startedAt'] ?? gmdate('c');
                        $timeAgo = $this->formatTimeAgo($startedAt);

                        $conversations[] = array(
                            'id' => $conversation['id'] ?? '',
                            'user' => array(
                                'email' => $conversation['userEmail'] ?? $conversation['userId'] ?? 'Anonymous',
                                'ip' => $conversation['metadata']['userInfo']['ip'] ?? ''
                            ),
                            'userEmail' => $conversation['userEmail'] ?? $conversation['userId'] ?? 'Anonymous',
                            'lastMessage' => is_array($conversation['lastMessage']) ? ($conversation['lastMessage']['content'] ?? '') : ($conversation['lastMessage'] ?? ''),
                            'messageCount' => $conversation['totalMessages'] ?? count($conversation['recentMessages'] ?? []),
                            'status' => $status,  // GUARANTEED string
                            'statusLabel' => $statusLabel,  // Pre-computed label
                            'startedAt' => $startedAt,
                            'timeAgo' => $timeAgo,  // Pre-computed time ago
                            'updatedAt' => $conversation['lastActivity'] ?? $conversation['startedAt'] ?? gmdate('c'),
                            'createdAt' => $conversation['startedAt'] ?? gmdate('c'),
                            'duration' => intval($this->calculateDuration($conversation)),
                            'products' => $conversation['products'] ?? [],
                            'coupons' => $conversation['coupons'] ?? [],
                            'tags' => $conversation['tags'] ?? [],
                            // Include metadata for tags and notes
                            'metadata' => array(
                                'tags' => $conversation['metadata']['tags'] ?? [],
                                'adminNotes' => $conversation['metadata']['adminNotes'] ?? []
                            )
                        );
                    }
                }
                
                wp_send_json_success(array(
                    'conversations' => $conversations,
                    'total' => $response_data['data']['pagination']['totalCount'] ?? 0,
                    'pagination' => array(
                        'currentPage' => $response_data['data']['pagination']['page'] ?? 1,
                        'totalPages' => $response_data['data']['pagination']['totalPages'] ?? 1,
                        'total' => $response_data['data']['pagination']['totalCount'] ?? 0
                    )
                ));
            } else {
                wp_send_json_error($response_data['error'] ?? 'Unknown API error');
            }
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('API request failed with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Load individual conversation with full message history
     */
    public function ajax_load_conversation() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $conversation_id = isset($_POST['conversation_id']) ? sanitize_text_field(wp_unslash($_POST['conversation_id'])) : '';

        if (empty($conversation_id)) {
            wp_send_json_error(esc_html__('Conversation ID is required.', 'convertybot'));
        }
        $url = $api_url . '/wp-admin/conversations/' . $conversation_id;
        
        $response = wp_remote_get($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30,
            'sslverify' => false // Disable SSL verification for self-signed certificates
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code === 200) {
            $response_data = json_decode($body, true);
            
            if ($response_data && isset($response_data['success']) && $response_data['success']) {
                // Transform backend response to expected format
                $conversation_data = $response_data['data'];
                $session = $conversation_data['session'] ?? [];
                $messages = $conversation_data['messages'] ?? [];
                
                // Transform messages to expected format
                $transformed_messages = array();
                foreach ($messages as $message) {
                    $transformed_messages[] = array(
                        'id' => $message['id'] ?? '',
                        'content' => $message['content'] ?? '',
                        'isBot' => in_array($message['type'] ?? 'user', ['bot', 'ai', 'assistant', 'system']),
                        'createdAt' => $message['timestamp'] ?? gmdate('c'),
                        'readReceipt' => $message['isRead'] ?? false,
                        'reactions' => $message['reactions'] ?? [],
                        'products' => $message['products'] ?? [],
                        'coupons' => $message['coupons'] ?? [],
                        'metadata' => $message['metadata'] ?? []
                    );
                }

                // Get notes from the correct location
                $adminNotes = [];
                if (!empty($session['metadata']['adminNotes'])) {
                    $adminNotes = $session['metadata']['adminNotes'];
                } elseif (!empty($session['adminNotes'])) {
                    $adminNotes = $session['adminNotes'];
                }

                // Get tags from the correct location
                $tags = [];
                if (!empty($session['metadata']['tags'])) {
                    $tags = $session['metadata']['tags'];
                }

                wp_send_json_success(array(
                    'id' => $session['id'] ?? $conversation_id,
                    'user' => array(
                        'email' => $session['userEmail'] ?? $session['userId'] ?? 'Anonymous',
                        'ip' => $session['metadata']['userInfo']['ip'] ?? ''
                    ),
                    'status' => $session['status'] ?? 'active',
                    'createdAt' => $session['startedAt'] ?? gmdate('c'),
                    'updatedAt' => $session['lastActivity'] ?? $session['startedAt'] ?? gmdate('c'),
                    'duration' => intval($this->calculateDuration($session)),
                    'messages' => $transformed_messages,
                    'adminNotes' => $adminNotes,
                    'tags' => $tags,
                    'stats' => $conversation_data['stats'] ?? [],
                    // Include metadata for tags and notes
                    'metadata' => array(
                        'tags' => $tags,
                        'adminNotes' => $adminNotes
                    )
                ));
            } else {
                wp_send_json_error($response_data['error'] ?? 'Unknown API error');
            }
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('API request failed with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Export conversations in various formats
     */
    public function ajax_export_conversations() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }
        
        $format = sanitize_text_field(wp_unslash($_POST['format'] ?? 'csv'));
        $raw_ids = isset($_POST['conversation_ids']) ? wp_unslash($_POST['conversation_ids']) : array();
        $conversation_ids = is_array($raw_ids) ? array_map('sanitize_text_field', $raw_ids) : array();
        $export_all = isset($_POST['export_all']) && (sanitize_text_field(wp_unslash($_POST['export_all'])) === 'true' || $_POST['export_all'] === true);
        $include_options = array(
            'messages' => isset($_POST['include_messages']) ? (bool) $_POST['include_messages'] : true,
            'reactions' => isset($_POST['include_reactions']) ? (bool) $_POST['include_reactions'] : true,
            'metadata' => isset($_POST['include_metadata']) ? (bool) $_POST['include_metadata'] : true,
            'products' => isset($_POST['include_products']) ? (bool) $_POST['include_products'] : true,
            'coupons' => isset($_POST['include_coupons']) ? (bool) $_POST['include_coupons'] : true,
            'notes' => isset($_POST['include_notes']) ? (bool) $_POST['include_notes'] : false
        );
        $url = $api_url . '/admin/conversations/export';

        $body_data = array(
            'format' => $format,
            'conversation_ids' => $conversation_ids,
            'export_all' => $export_all,
            'include' => $include_options
        );
        
        $response = wp_remote_post($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 120
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code === 200) {
            $data = json_decode($body, true);
            // Backend returns { success: true, data: { format, conversations, ... } }
            // We need to pass the inner data to the frontend
            if (isset($data['success']) && $data['success'] && isset($data['data'])) {
                wp_send_json_success($data['data']);
            } else if (isset($data['conversations'])) {
                // Direct format without wrapper
                wp_send_json_success($data);
            } else {
                wp_send_json_success($data);
            }
        } else {
            $error_data = json_decode($body, true);
            /* translators: %d: HTTP status code */
            $error_message = isset($error_data['error']) ? $error_data['error'] : sprintf(esc_html__('Export failed with status code: %1$d', 'convertybot'), $status_code);
            wp_send_json_error($error_message);
        }
    }

    /**
     * AJAX: Save admin note for conversation
     */
    public function ajax_save_note() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $conversation_id = isset($_POST['conversation_id']) ? sanitize_text_field(wp_unslash($_POST['conversation_id'])) : '';
        $note_text = isset($_POST['note_text']) ? sanitize_textarea_field(wp_unslash($_POST['note_text'])) : '';
        $priority = sanitize_text_field(wp_unslash($_POST['priority'] ?? 'medium'));

        if (empty($conversation_id) || empty($note_text)) {
            wp_send_json_error(esc_html__('Conversation ID and note text are required.', 'convertybot'));
        }
        
        // Validate priority
        $valid_priorities = array('low', 'medium', 'high', 'urgent');
        if (!in_array($priority, $valid_priorities)) {
            $priority = 'medium';
        }
        
        // Get current WordPress user info
        $current_user = wp_get_current_user();
        $admin_name = $current_user->display_name ?: $current_user->user_login ?: 'Admin';

        $url = $api_url . '/admin/conversations/' . $conversation_id . '/notes';

        $body_data = array(
            'note' => $note_text,
            'priority' => $priority,
            'createdBy' => $admin_name
        );

        $response = wp_remote_post($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);

        if ($status_code === 200 || $status_code === 201) {
            $data = json_decode($body, true);
            // Return the backend response directly without double-wrapping
            wp_send_json($data);
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to save note with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Save tags for a conversation
     */
    public function ajax_save_tags() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $conversation_id = isset($_POST['conversation_id']) ? sanitize_text_field(wp_unslash($_POST['conversation_id'])) : '';
        $tags_input = isset($_POST['tags']) ? sanitize_text_field(wp_unslash($_POST['tags'])) : '';

        if (empty($conversation_id) || empty($tags_input)) {
            wp_send_json_error(esc_html__('Conversation ID and tags are required.', 'convertybot'));
        }

        // Parse tags from comma-separated string
        $tags = array_map('trim', explode(',', $tags_input));
        $tags = array_filter($tags); // Remove empty tags

        if (empty($tags)) {
            wp_send_json_error(esc_html__('At least one valid tag is required.', 'convertybot'));
        }
        
        $url = $api_url . '/admin/conversations/' . $conversation_id . '/tags';
        
        $body_data = array(
            'tags' => $tags
        );
        
        $response = wp_remote_post($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 30
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code === 200 || $status_code === 201) {
            $data = json_decode($body, true);
            // Return the backend response directly without double-wrapping
            wp_send_json($data);
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to save tags with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Get tags for a conversation
     */
    public function ajax_get_conversation_tags() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $conversation_id = isset($_POST['conversation_id']) ? sanitize_text_field(wp_unslash($_POST['conversation_id'])) : '';

        if (empty($conversation_id)) {
            wp_send_json_error(esc_html__('Conversation ID is required.', 'convertybot'));
        }
        
        $url = $api_url . '/admin/conversations/' . $conversation_id . '/tags';
        
        $response = wp_remote_get($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'timeout' => 30,
            'sslverify' => false // Disable SSL verification for self-signed certificates
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);
        $body = wp_remote_retrieve_body($response);
        
        if ($status_code === 200) {
            $data = json_decode($body, true);
            // Return the backend response directly without double-wrapping
            wp_send_json($data);
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to get tags with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Delete selected conversations
     */
    public function ajax_delete_conversations() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $raw_ids = isset($_POST['conversation_ids']) ? wp_unslash($_POST['conversation_ids']) : array();
        $conversation_ids = is_array($raw_ids) ? array_map('sanitize_text_field', $raw_ids) : array();

        if (empty($conversation_ids)) {
            wp_send_json_error(esc_html__('No conversations selected for deletion.', 'convertybot'));
        }
        $url = $api_url . '/admin/conversations/bulk-delete';
        
        $body_data = array(
            'conversation_ids' => $conversation_ids
        );
        
        $response = wp_remote_request($url, array(
            'method' => 'DELETE',
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 200) {
            wp_send_json_success(array(
                /* translators: %d: number of conversations deleted */
                'message' => sprintf(esc_html__('%1$d conversations deleted successfully.', 'convertybot'), count($conversation_ids))
            ));
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to delete conversations with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Update conversation status (resolved, etc.)
     */
    public function ajax_update_conversation_status() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $raw_ids = isset($_POST['conversation_ids']) ? wp_unslash($_POST['conversation_ids']) : array();
        $conversation_ids = is_array($raw_ids) ? array_map('sanitize_text_field', $raw_ids) : array();
        $new_status = sanitize_text_field(wp_unslash($_POST['status'] ?? ''));

        if (empty($conversation_ids) || empty($new_status)) {
            wp_send_json_error(esc_html__('Conversation IDs and status are required.', 'convertybot'));
        }
        $url = $api_url . '/admin/conversations/bulk-update-status';
        
        $body_data = array(
            'conversation_ids' => $conversation_ids,
            'status' => $new_status
        );
        
        $response = wp_remote_post($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 200) {
            wp_send_json_success(array(
                /* translators: %d: number of conversations updated */
                'message' => sprintf(esc_html__('%1$d conversations updated successfully.', 'convertybot'), count($conversation_ids))
            ));
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to update conversation status with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Add tag to conversations
     */
    public function ajax_add_conversation_tag() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_conversations_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        $raw_ids = isset($_POST['conversation_ids']) ? wp_unslash($_POST['conversation_ids']) : array();
        $conversation_ids = is_array($raw_ids) ? array_map('sanitize_text_field', $raw_ids) : array();
        $tag = sanitize_text_field(wp_unslash($_POST['tag'] ?? ''));

        if (empty($conversation_ids) || empty($tag)) {
            wp_send_json_error(esc_html__('Conversation IDs and tag are required.', 'convertybot'));
        }

        $url = $api_url . '/wp-admin/conversations/bulk-add-tag';
        
        $body_data = array(
            'conversation_ids' => $conversation_ids,
            'tag' => $tag
        );
        
        $response = wp_remote_post($url, array(
            'headers' => array(
                'X-API-Key' => $options['api_key'],
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode($body_data),
            'timeout' => 60
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error($response->get_error_message());
        }
        
        $status_code = wp_remote_retrieve_response_code($response);

        if ($status_code === 200) {
            wp_send_json_success(array(
                /* translators: %1$s: tag name, %2$d: number of conversations */
                'message' => sprintf(esc_html__('Tag "%1$s" added to %2$d conversation(s) successfully.', 'convertybot'), $tag, count($conversation_ids))
            ));
        } else {
            /* translators: %d: HTTP status code */
            wp_send_json_error(sprintf(esc_html__('Failed to add tag with status code: %1$d', 'convertybot'), $status_code));
        }
    }

    /**
     * AJAX: Toggle coupon rule status
     */
    public function ajax_toggle_coupon_rule() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_send_json_error(esc_html__('Security check failed.', 'convertybot'));
            return;
        }

        $rule_id = isset($_POST['rule_id']) ? intval($_POST['rule_id']) : 0;
        $is_active = isset($_POST['is_active']) ? intval($_POST['is_active']) : 0;

        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        $result = $coupon_manager->update_coupon_rule($rule_id, array('is_active' => $is_active));

        // wpdb->update returns: number of rows updated, 0 if no change needed, false on error
        // We should return success if result is not false (even if 0 rows updated)
        if ($result !== false) {
            wp_send_json_success(array(
                'message' => esc_html__('Rule status updated successfully.', 'convertybot'),
                'rule_id' => $rule_id,
                'is_active' => $is_active
            ));
        } else {
            wp_send_json_error(esc_html__('Failed to update rule status.', 'convertybot'));
        }
    }
    
    /**
     * AJAX: Create coupon rule
     */
    public function ajax_create_coupon_rule() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_send_json_error(esc_html__('Security check failed.', 'convertybot'));
            return;
        }

        // Pass min_* fields directly (NOT in a sub-array)
        $rule_data = array(
            'rule_name' => isset($_POST['rule_name']) ? sanitize_text_field(wp_unslash($_POST['rule_name'])) : '',
            'rule_type' => isset($_POST['rule_type']) ? sanitize_text_field(wp_unslash($_POST['rule_type'])) : '',
            'target_ids' => isset($_POST['target_ids']) ? sanitize_text_field(wp_unslash($_POST['target_ids'])) : '',
            'discount_type' => sanitize_text_field(wp_unslash($_POST['discount_type'] ?? '')),
            'discount_value' => isset($_POST['discount_value']) ? floatval($_POST['discount_value']) : 0,
            'max_discount' => !empty($_POST['max_discount']) ? floatval($_POST['max_discount']) : null,
            'min_cart_amount' => isset($_POST['min_cart_amount']) ? floatval($_POST['min_cart_amount']) : 0,
            'usage_limit' => isset($_POST['usage_limit']) ? intval($_POST['usage_limit']) : 0,
            'expiry_hours' => isset($_POST['expiry_hours']) ? intval($_POST['expiry_hours']) : 0,
            // Pass these fields DIRECTLY
            'min_engagement_score' => !empty($_POST['min_engagement_score']) ? intval($_POST['min_engagement_score']) : 0,
            'min_time_spent' => !empty($_POST['min_time_spent']) ? intval($_POST['min_time_spent']) : 0,
            'min_clicks' => !empty($_POST['min_clicks']) ? intval($_POST['min_clicks']) : 0,
            'min_messages' => !empty($_POST['min_messages']) ? intval($_POST['min_messages']) : 0,
            'conditions' => null // Legacy field, kept for compatibility
        );

        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        $result = $coupon_manager->create_coupon_rule($rule_data);

        if ($result !== false) {
            wp_send_json_success();
        } else {
            wp_send_json_error(esc_html__('Failed to create coupon rule.', 'convertybot'));
        }
    }
    
    /**
     * AJAX: Update coupon rule
     */
    public function ajax_update_coupon_rule() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $rule_id = isset($_POST['rule_id']) ? intval($_POST['rule_id']) : 0;

        // Pass min_* fields directly (same as ajax_create_coupon_rule)
        // This ensures sync_rule_to_backend receives these fields correctly
        $rule_data = array(
            'rule_name' => isset($_POST['rule_name']) ? sanitize_text_field(wp_unslash($_POST['rule_name'])) : '',
            'rule_type' => isset($_POST['rule_type']) ? sanitize_text_field(wp_unslash($_POST['rule_type'])) : '',
            'target_ids' => isset($_POST['target_ids']) ? sanitize_text_field(wp_unslash($_POST['target_ids'])) : '',
            'discount_type' => sanitize_text_field(wp_unslash($_POST['discount_type'] ?? '')),
            'discount_value' => isset($_POST['discount_value']) ? floatval($_POST['discount_value']) : 0,
            'max_discount' => !empty($_POST['max_discount']) ? floatval($_POST['max_discount']) : null,
            'min_cart_amount' => isset($_POST['min_cart_amount']) ? floatval($_POST['min_cart_amount']) : 0,
            'usage_limit' => isset($_POST['usage_limit']) ? intval($_POST['usage_limit']) : 0,
            'expiry_hours' => isset($_POST['expiry_hours']) ? intval($_POST['expiry_hours']) : 0,
            // Pass these fields DIRECTLY (not in conditions sub-array)
            'min_engagement_score' => !empty($_POST['min_engagement_score']) ? intval($_POST['min_engagement_score']) : 0,
            'min_time_spent' => !empty($_POST['min_time_spent']) ? intval($_POST['min_time_spent']) : 0,
            'min_clicks' => !empty($_POST['min_clicks']) ? intval($_POST['min_clicks']) : 0,
            'min_messages' => !empty($_POST['min_messages']) ? intval($_POST['min_messages']) : 0,
            'conditions' => null // Legacy field, kept for compatibility
        );

        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        $result = $coupon_manager->update_coupon_rule($rule_id, $rule_data);

        if ($result !== false) {
            wp_send_json_success();
        } else {
            wp_send_json_error(esc_html__('Failed to update coupon rule.', 'convertybot'));
        }
    }
    
    /**
     * AJAX: Get coupon rule
     */
    public function ajax_get_coupon_rule() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $rule_id = isset($_POST['rule_id']) ? intval($_POST['rule_id']) : 0;

        global $wpdb;
        $table = $wpdb->prefix . 'convertybot_coupon_rules';

        $rule = $wpdb->get_row(
            $wpdb->prepare("SELECT * FROM $table WHERE id = %d", $rule_id)
        );

        if ($rule) {
            wp_send_json_success($rule);
        } else {
            wp_send_json_error(esc_html__('Rule not found.', 'convertybot'));
        }
    }
    
    /**
     * AJAX: Delete coupon rule
     */
    public function ajax_delete_coupon_rule() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $rule_id = isset($_POST['rule_id']) ? intval($_POST['rule_id']) : 0;

        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        $result = $coupon_manager->delete_coupon_rule($rule_id);

        if ($result !== false) {
            wp_send_json_success();
        } else {
            wp_send_json_error(esc_html__('Failed to delete coupon rule.', 'convertybot'));
        }
    }
    
    /**
     * AJAX: Search products for picker
     */
    public function ajax_search_products() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $category = isset($_POST['category']) ? intval($_POST['category']) : 0;
        $stock_status = sanitize_text_field(wp_unslash($_POST['stock_status'] ?? ''));
        $product_ids = sanitize_text_field(wp_unslash($_POST['product_ids'] ?? ''));
        $page = isset($_POST['page']) ? intval($_POST['page']) : 1;
        $per_page = isset($_POST['per_page']) ? intval($_POST['per_page']) : 20;
        
        $args = array(
            'status' => 'publish',
            'limit' => $per_page,
            'page' => $page,
            'orderby' => 'title',
            'order' => 'ASC'
        );
        
        if (!empty($product_ids)) {
            $ids = array_map('intval', explode(',', $product_ids));
            $ids = array_filter($ids, function($id) { return $id > 0; });
            if (!empty($ids)) {
                $args['include'] = $ids;
                $args['limit'] = count($ids);
                $args['page'] = 1;
            }
        } else {
            if (!empty($search)) {
                $args['s'] = $search;
            }
            
            if ($category > 0) {
                $args['tax_query'] = array(
                    array(
                        'taxonomy' => 'product_cat',
                        'field'    => 'term_id',
                        'terms'    => $category,
                    ),
                );
            }
            
            if (!empty($stock_status)) {
                $args['stock_status'] = $stock_status;
            }
        }
        
        $products = wc_get_products($args);
        $products_data = array();
        
        foreach ($products as $product) {
            $image_id = $product->get_image_id();
            $image_url = $image_id ? wp_get_attachment_image_url($image_id, 'thumbnail') : wc_placeholder_img_src('thumbnail');
            
            $products_data[] = array(
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'sku' => $product->get_sku(),
                'price' => $product->get_price_html(),
                'stock_status' => $product->get_stock_status(),
                'image_url' => $image_url,
                'permalink' => get_permalink($product->get_id())
            );
        }
        
        // Get total count for pagination
        $total_args = $args;
        unset($total_args['limit'], $total_args['page']);
        $total_products = wc_get_products(array_merge($total_args, array('return' => 'ids', 'limit' => -1)));
        $total_count = count($total_products);
        
        wp_send_json_success(array(
            'products' => $products_data,
            'total' => $total_count,
            'pages' => ceil($total_count / $per_page),
            'current_page' => $page
        ));
    }
    
    /**
     * AJAX: Search categories for picker
     */
    public function ajax_search_categories() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        $search = sanitize_text_field(wp_unslash($_POST['search'] ?? ''));
        $parent = isset($_POST['parent']) ? intval($_POST['parent']) : 0;
        $category_ids = sanitize_text_field(wp_unslash($_POST['category_ids'] ?? ''));
        
        $args = array(
            'taxonomy' => 'product_cat',
            'orderby' => 'name',
            'order' => 'ASC',
            'hide_empty' => false
        );
        
        if (!empty($category_ids)) {
            $ids = array_map('intval', explode(',', $category_ids));
            $ids = array_filter($ids, function($id) { return $id > 0; });
            if (!empty($ids)) {
                $args['include'] = $ids;
            }
        } else {
            $args['parent'] = $parent;
            
            if (!empty($search)) {
                $args['name__like'] = $search;
            }
        }
        
        $categories = get_terms($args);
        $categories_data = array();
        
        foreach ($categories as $category) {
            $thumbnail_id = get_term_meta($category->term_id, 'thumbnail_id', true);
            $image_url = $thumbnail_id ? wp_get_attachment_image_url($thumbnail_id, 'thumbnail') : '';
            
            $categories_data[] = array(
                'id' => $category->term_id,
                'name' => $category->name,
                'slug' => $category->slug,
                'count' => $category->count,
                'parent' => $category->parent,
                'image_url' => $image_url,
                'has_children' => get_term_children($category->term_id, 'product_cat') ? true : false
            );
        }
        
        wp_send_json_success(array(
            'categories' => $categories_data,
            'parent' => $parent
        ));
    }
    
    /**
     * AJAX: Refresh analytics data
     */
    public function ajax_refresh_analytics() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_analytics_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }
        
        try {
            $analytics = ConvertyBot_Analytics::get_instance();
            $date_range = sanitize_text_field(wp_unslash($_POST['date_range'] ?? '30'));
            $comparison_period = sanitize_text_field(wp_unslash($_POST['comparison_period'] ?? 'previous_period'));
            
            $dashboard_data = [
                'session_stats' => $analytics->get_session_stats($date_range),
                'conversion_funnel' => $analytics->get_conversion_funnel($date_range),
                'top_products' => $analytics->get_top_products($date_range, 15),
                'real_time_stats' => $analytics->get_real_time_stats()
            ];
            
            $comparison_data = $analytics->get_comparison_data($date_range, $comparison_period);
            
            wp_send_json_success([
                'dashboard_data' => $dashboard_data,
                'comparison_data' => $comparison_data,
                'last_updated' => current_time('H:i:s')
            ]);

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to refresh analytics data: %1$s', 'convertybot'), $e->getMessage()));
        }
    }
    
    /**
     * AJAX: Export analytics data
     */
    public function ajax_export_analytics() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_analytics_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        try {
            $analytics = ConvertyBot_Analytics::get_instance();
            $format = sanitize_text_field(wp_unslash($_POST['format'] ?? 'csv'));
            $date_range = sanitize_text_field(wp_unslash($_POST['date_range'] ?? '30'));
            $start_date = gmdate('Y-m-d', strtotime("-{$date_range} days"));
            $end_date = gmdate('Y-m-d');

            $export_data = $analytics->export_analytics_data($start_date, $end_date, $format);

            if ($export_data === false) {
                wp_send_json_error(esc_html__('No data available for export.', 'convertybot'));
            }

            $filename = 'convertybot-analytics-' . gmdate('Y-m-d') . '.' . $format;

            // Set appropriate headers for download
            header('Content-Type: ' . ($format === 'csv' ? 'text/csv' : 'application/json'));
            header('Content-Disposition: attachment; filename="' . $filename . '"');
            header('Cache-Control: must-revalidate, post-check=0, pre-check=0');

            // Output export data - CSV is pre-sanitized, JSON is re-encoded for safety
            if ($format === 'json') {
                $decoded = json_decode($export_data, true);
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, data is re-encoded for safety
                echo wp_json_encode($decoded);
            } else {
                // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV file download, data is pre-sanitized in export function
                echo $export_data;
            }
            wp_die();

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to export analytics data: %1$s', 'convertybot'), $e->getMessage()));
        }
    }
    
    /**
     * AJAX: Get specific analytics data for charts
     */
    public function ajax_get_analytics_data() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_analytics_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        // Get plugin instance and decrypted options
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
        }

        $options = $plugin_instance->get_options(); // This returns decrypted options
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
        }

        try {
            $data_type = sanitize_text_field(wp_unslash($_POST['data_type'] ?? ''));
            $date_range = sanitize_text_field(wp_unslash($_POST['date_range'] ?? '30'));

            // Calculate date range
            $start_date = gmdate('Y-m-d', strtotime("-{$date_range} days"));
            $end_date = gmdate('Y-m-d');

            // Build API request URL based on data type
            $endpoint = '';
            $query_params = array(
                'startDate' => $start_date,
                'endDate' => $end_date
            );

            switch ($data_type) {
                case 'revenue_trends':
                    $endpoint = '/analytics/sales';
                    $query_params['granularity'] = 'day';
                    break;
                case 'hourly_pattern':
                    $endpoint = '/analytics/traffic';
                    $query_params['groupBy'] = 'hour';
                    break;
                case 'device_breakdown':
                    $endpoint = '/analytics/devices';
                    break;
                case 'ai_performance':
                    $endpoint = '/analytics/ai-performance';
                    break;
                case 'real_time':
                    $endpoint = '/analytics/real-time';
                    break;
                default:
                    wp_send_json_error(esc_html__('Invalid data type requested.', 'convertybot'));
                    return;
            }

            $query_string = http_build_query(array_filter($query_params));
            $url = $api_url . $endpoint . '?' . $query_string;

            $response = wp_remote_get($url, array(
                'headers' => array(
                    'X-API-Key' => $options['api_key'],
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 30,
                'sslverify' => false // Disable SSL verification for self-signed certificates
            ));

            if (is_wp_error($response)) {
                wp_send_json_error($response->get_error_message());
            }

            $status_code = wp_remote_retrieve_response_code($response);
            $body = wp_remote_retrieve_body($response);

            if ($status_code === 200) {
                $response_data = json_decode($body, true);

                if ($response_data && isset($response_data['success']) && $response_data['success']) {
                    wp_send_json_success($response_data['data']);
                } else {
                    $error_message = isset($response_data['error']) ? $response_data['error'] : 'Unknown error';
                    wp_send_json_error($error_message);
                }
            } else {
                /* translators: %d: HTTP status code */
                wp_send_json_error(sprintf(esc_html__('Failed to fetch analytics data from API. Status code: %1$d', 'convertybot'), $status_code));
            }

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to get analytics data: %1$s', 'convertybot'), $e->getMessage()));
        }
    }
    
    /**
     * AJAX: Save settings from configuration page
     */
    public function ajax_save_settings() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
        }

        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_admin_nonce')) {
            wp_send_json_error(esc_html__('Security check failed.', 'convertybot'));
        }

        try {
            // Get current options
            $options = get_option('convertybot_options', array());

            // Update only the fields that are being sent
            if (isset($_POST['chatbot_enabled'])) {
                $options['chatbot_enabled'] = (bool) $_POST['chatbot_enabled'];
            }

            if (isset($_POST['auto_open'])) {
                $options['auto_open'] = (bool) $_POST['auto_open'];
            }

            if (isset($_POST['background_color'])) {
                $options['background_color'] = sanitize_hex_color(wp_unslash($_POST['background_color']));
            }

            if (isset($_POST['secondary_color'])) {
                $options['secondary_color'] = sanitize_hex_color(wp_unslash($_POST['secondary_color']));
            }

            if (isset($_POST['header_text'])) {
                $options['header_text'] = sanitize_text_field(wp_unslash($_POST['header_text']));
            }

            if (isset($_POST['button_text'])) {
                $options['button_text'] = sanitize_text_field(wp_unslash($_POST['button_text']));
            }

            if (isset($_POST['chatbot_name'])) {
                $options['chatbot_name'] = sanitize_text_field(wp_unslash($_POST['chatbot_name']));
            }

            if (isset($_POST['chatbot_persona'])) {
                $options['chatbot_persona'] = sanitize_text_field(wp_unslash($_POST['chatbot_persona']));
            }

            if (isset($_POST['chatbot_gender'])) {
                $options['chatbot_gender'] = sanitize_text_field(wp_unslash($_POST['chatbot_gender']));
            }

            if (isset($_POST['welcome_message'])) {
                $options['welcome_message'] = sanitize_textarea_field(wp_unslash($_POST['welcome_message']));
            }

            if (isset($_POST['typing_speed'])) {
                $options['typing_speed'] = sanitize_text_field(wp_unslash($_POST['typing_speed']));
            }

            if (isset($_POST['sound_enabled'])) {
                $options['sound_enabled'] = (bool) $_POST['sound_enabled'];
            }

            if (isset($_POST['sound_volume'])) {
                $options['sound_volume'] = floatval($_POST['sound_volume']);
            }

            if (isset($_POST['show_timestamps'])) {
                $options['show_timestamps'] = (bool) $_POST['show_timestamps'];
            }

            if (isset($_POST['show_typing_indicator'])) {
                $options['show_typing_indicator'] = (bool) $_POST['show_typing_indicator'];
            }

            if (isset($_POST['conversation_persistence'])) {
                $options['conversation_persistence'] = (bool) $_POST['conversation_persistence'];
            }

            if (isset($_POST['emoji_reactions'])) {
                $options['emoji_reactions'] = (bool) $_POST['emoji_reactions'];
            }

            if (isset($_POST['show_online_status'])) {
                $options['show_online_status'] = (bool) $_POST['show_online_status'];
            }

            if (isset($_POST['response_suggestions'])) {
                $options['response_suggestions'] = (bool) $_POST['response_suggestions'];
            }

            if (isset($_POST['theme_mode'])) {
                $options['theme_mode'] = sanitize_text_field(wp_unslash($_POST['theme_mode']));
            }

            if (isset($_POST['show_on_pages'])) {
                $raw_pages = wp_unslash($_POST['show_on_pages']);
                $options['show_on_pages'] = is_array($raw_pages) ? array_map('sanitize_text_field', $raw_pages) : array();
            }

            // Handle api_url — also sync to convertybot_backend_url for engagement SDK
            $api_url_changed = false;
            if (isset($_POST['api_url'])) {
                $new_url = esc_url_raw(wp_unslash($_POST['api_url']));
                if (!empty($new_url)) {
                    $old_url = isset($options['api_url']) ? $options['api_url'] : '';
                    $options['api_url'] = rtrim($new_url, '/');
                    update_option('convertybot_backend_url', $options['api_url']);
                    if ($old_url !== $options['api_url']) {
                        $api_url_changed = true;
                    }
                }
            }

            // Handle engagement_level (int 1-7, clamped)
            if (isset($_POST['engagement_level'])) {
                $options['engagement_level'] = max(1, min(7, intval($_POST['engagement_level'])));
            }

            // Handle engagement_tracking checkbox (presence means true, absence means false)
            $options['engagement_tracking'] = isset($_POST['engagement_tracking']) && $_POST['engagement_tracking'] === '1';

            // Handle show_cookie_consent option (checkbox - presence means true)
            $options['show_cookie_consent'] = isset($_POST['show_cookie_consent']) && $_POST['show_cookie_consent'] === '1';

            // Save options
            update_option('convertybot_options', $options);

            // Synchronize chatbot name with MongoDB backend
            $this->sync_chatbot_settings_to_backend($options);

            // Auto re-register with backend when API URL changes
            if ($api_url_changed) {
                $plugin_instance = convertybot();
                if ($plugin_instance && method_exists($plugin_instance, 'register_shop')) {
                    $plugin_instance->register_shop();
                }
            }

            wp_send_json_success(array(
                'message' => esc_html__('Settings saved successfully!', 'convertybot'),
            ));

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('An error occurred while saving settings: %1$s', 'convertybot'), $e->getMessage()));
        }
    }

    /**
     * Synchronize chatbot settings (name, persona, etc.) to MongoDB backend
     */
    private function sync_chatbot_settings_to_backend($options) {
        try {
            $api_url = convertybot()->get_api_url();
            $api_key = convertybot()->decrypt_api_key($options['api_key']);

            if (empty($api_key)) {
                return;
            }

            // Prepare persona settings to sync
            $persona_settings = array(
                'chatbotName' => isset($options['chatbot_name']) ? $options['chatbot_name'] : 'AI Assistant',
                'chatbotGender' => isset($options['chatbot_gender']) ? $options['chatbot_gender'] : 'neutral',
                'voicePersonality' => isset($options['chatbot_persona']) ? $options['chatbot_persona'] : 'friendly',
                'responseStyle' => 'conversational'
            );

            // Prepare engagement settings to sync
            $engagement_settings = array(
                'engagementLevel' => isset($options['engagement_level']) ? intval($options['engagement_level']) : 4,
                'enableProactive' => isset($options['engagement_level']) && intval($options['engagement_level']) > 1
            );

            // Send to backend API
            wp_remote_post($api_url . '/admin/update-persona-settings', array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $api_key
                ),
                'body' => json_encode(array(
                    'personaSettings' => $persona_settings,
                    'engagementSettings' => $engagement_settings
                )),
                'timeout' => 15,
                'sslverify' => false
            ));

        } catch (Exception $e) {
            // Silently fail - settings sync is not critical
        }
    }

    /**
     * Calculate conversation duration in seconds
     */
    private function calculateDuration($conversation) {
        if (!isset($conversation['startedAt'])) {
            return 0;
        }

        $start_time = strtotime($conversation['startedAt']);
        $end_time = isset($conversation['endedAt']) ?
            strtotime($conversation['endedAt']) :
            (isset($conversation['lastActivity']) ? strtotime($conversation['lastActivity']) : time());

        return max(0, $end_time - $start_time);
    }

    /**
     * Format timestamp to human-readable "time ago" string
     *
     * @param string $timestamp ISO 8601 timestamp
     * @return string Human-readable time ago string
     */
    private function formatTimeAgo($timestamp) {
        if (empty($timestamp)) {
            return __('Just now', 'convertybot');
        }

        $time = strtotime($timestamp);
        if ($time === false) {
            return __('Just now', 'convertybot');
        }

        $now = time();
        $diff = $now - $time;

        if ($diff < 0) {
            return __('Just now', 'convertybot');
        }

        $seconds = $diff;
        $minutes = floor($seconds / 60);
        $hours = floor($minutes / 60);
        $days = floor($hours / 24);
        $weeks = floor($days / 7);
        $months = floor($days / 30);

        if ($months > 0) {
            /* translators: %d: number of months */
            return sprintf(_n('%1$d month ago', '%1$d months ago', $months, 'convertybot'), $months);
        }
        if ($weeks > 0) {
            /* translators: %d: number of weeks */
            return sprintf(_n('%1$d week ago', '%1$d weeks ago', $weeks, 'convertybot'), $weeks);
        }
        if ($days > 0) {
            /* translators: %d: number of days */
            return sprintf(_n('%1$d day ago', '%1$d days ago', $days, 'convertybot'), $days);
        }
        if ($hours > 0) {
            /* translators: %d: number of hours */
            return sprintf(_n('%1$d hour ago', '%1$d hours ago', $hours, 'convertybot'), $hours);
        }
        if ($minutes > 0) {
            /* translators: %d: number of minutes */
            return sprintf(_n('%1$d minute ago', '%1$d minutes ago', $minutes, 'convertybot'), $minutes);
        }

        return __('Just now', 'convertybot');
    }

    /**
     * Show subscription status notices on all admin pages
     */
    public function show_subscription_notices() {
        // Only show on ConvertyBot admin pages
        $screen = get_current_screen();
        if (!$screen || strpos($screen->id, 'convertybot') === false) {
            return;
        }

        // Get subscription status from backend
        $options = get_option('convertybot_options');
        $api_key_encrypted = $options['api_key'] ?? '';

        if (!$api_key_encrypted) {
            return;
        }

        $plugin_instance = convertybot();
        $api_url = '';
        $api_key = '';

        if ($plugin_instance) {
            // Get API URL
            if (method_exists($plugin_instance, 'get_api_url')) {
                $api_url = $plugin_instance->get_api_url();
            }

            // Decrypt API key
            if (method_exists($plugin_instance, 'decrypt_api_key')) {
                $api_key = $plugin_instance->decrypt_api_key($api_key_encrypted);
            } else {
                $api_key = $api_key_encrypted;
            }
        }

        if (!$api_url || !$api_key) {
            return;
        }

        // Fetch real-time subscription data
        $response = wp_remote_get($api_url . '/v1/shops/status', array(
            'headers' => array(
                'X-API-Key' => $api_key,
                'Content-Type' => 'application/json'
            ),
            'timeout' => 5,
            'sslverify' => false  // Disable SSL verification for local/test environments
        ));

        $subscription_status = 'trial';
        $subscription_tier = 'free';
        $trial_ends_at = '';

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // Fallback to cached data if API fails
            $subscription_status = $options['subscription_status'] ?? 'trial';
            $subscription_tier = $options['subscription_tier'] ?? 'free';
            $trial_ends_at = $options['trial_ends_at'] ?? '';
        } else {
            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            if ($data && isset($data['success']) && $data['success']) {
                $shop_data = $data['shop'] ?? array();
                $subscription_status = $shop_data['subscriptionStatus'] ?? 'trial';
                $subscription_tier = $shop_data['subscriptionTier'] ?? 'free';
                $trial_ends_at = $shop_data['trialEndsAt'] ?? '';
            } else {
                // Fallback to cached data
                $subscription_status = $options['subscription_status'] ?? 'trial';
                $subscription_tier = $options['subscription_tier'] ?? 'free';
                $trial_ends_at = $options['trial_ends_at'] ?? '';
            }
        }

        // Calculate days remaining for trial
        $days_remaining = 0;
        if ($subscription_status === 'trial' && $trial_ends_at) {
            $trial_end = new DateTime($trial_ends_at);
            $now = new DateTime();
            $diff = $now->diff($trial_end);
            $days_remaining = $diff->days;
            if ($trial_end < $now) {
                $days_remaining = 0;
                $subscription_status = 'expired';
            }
        }

        // Show expired notice
        if ($subscription_status === 'expired') {
            ?>
            <div class="notice notice-error is-dismissible convertybot-subscription-notice" style="border-left: 4px solid #d63638; padding: 15px; background: #fff; margin: 20px 20px 20px 0;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <span class="dashicons dashicons-warning" style="font-size: 32px; color: #d63638;"></span>
                    <div style="flex: 1;">
                        <h3 style="margin: 0 0 8px 0; font-size: 16px; color: #d63638;">
                            <?php esc_html_e('Subscription Expired', 'convertybot'); ?>
                        </h3>
                        <p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">
                            <?php esc_html_e('Your trial has expired and the AI chatbot is no longer active. Upgrade now to continue using the chatbot and access all features.', 'convertybot'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary" style="background: #d63638; border-color: #d63638; text-decoration: none;">
                            <?php esc_html_e('Upgrade Now', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }
        // Show trial ending soon notice (last 3 days)
        elseif ($subscription_status === 'trial' && $days_remaining <= 3 && $days_remaining > 0) {
            ?>
            <div class="notice notice-warning convertybot-subscription-notice" style="border-left: 4px solid #ffc107; padding: 15px; background: #fff; margin: 20px 20px 20px 0;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <span class="dashicons dashicons-clock" style="font-size: 32px; color: #ffc107;"></span>
                    <div style="flex: 1;">
                        <h3 style="margin: 0 0 8px 0; font-size: 16px; color: #856404;">
                            <?php
                            /* translators: %1$d: number of days remaining, %2$s: "day" or "days" */
                            echo esc_html(sprintf(
                                /* translators: %1$d: number of days remaining, %2$s: "day" or "days" */
                                __('Trial Ending in %1$d %2$s', 'convertybot'),
                                intval($days_remaining),
                                $days_remaining === 1 ? __('day', 'convertybot') : __('days', 'convertybot')
                            ));
                            ?>
                        </h3>
                        <p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">
                            <?php esc_html_e('Your free trial is ending soon. Upgrade now to continue using the AI chatbot without interruption.', 'convertybot'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary" style="text-decoration: none;">
                            <?php esc_html_e('View Plans', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }
        // Show cancelled subscription notice
        elseif ($subscription_status === 'cancelled') {
            ?>
            <div class="notice notice-info convertybot-subscription-notice" style="border-left: 4px solid #2271b1; padding: 15px; background: #fff; margin: 20px 20px 20px 0;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <span class="dashicons dashicons-info" style="font-size: 32px; color: #2271b1;"></span>
                    <div style="flex: 1;">
                        <h3 style="margin: 0 0 8px 0; font-size: 16px; color: #2271b1;">
                            <?php esc_html_e('Subscription Cancelled', 'convertybot'); ?>
                        </h3>
                        <p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">
                            <?php esc_html_e('Your subscription has been cancelled. You can still use the chatbot until the end of your billing period. Reactivate anytime to continue.', 'convertybot'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary" style="text-decoration: none;">
                            <?php esc_html_e('Reactivate Subscription', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            </div>
            <?php
        }
    }

    /**
     * AJAX handler for creating Stripe checkout session
     */
    public function ajax_create_checkout() {
        check_ajax_referer('convertybot_ajax_nonce', 'nonce');

        $tier = sanitize_text_field(wp_unslash($_POST['tier'] ?? ''));
        $billing_period = sanitize_text_field(wp_unslash($_POST['billingPeriod'] ?? 'monthly'));

        if (empty($tier)) {
            wp_send_json_error(array('error' => 'Tier is required'));
            return;
        }

        // Get plugin instance for API URL and API key
        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key_encrypted = $options['api_key'] ?? '';

        // Decrypt API key
        $api_key = $plugin->decrypt_api_key($api_key_encrypted);

        // Call backend API
        $response = wp_remote_post($api_url . '/v1/shops/upgrade', array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key
            ),
            'body' => json_encode(array(
                'tier' => $tier,
                'billingPeriod' => $billing_period
            )),
            'timeout' => 30,
            'sslverify' => false
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (wp_remote_retrieve_response_code($response) !== 200) {
            wp_send_json_error(array('error' => $data['error'] ?? 'Failed to create checkout session'));
            return;
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX handler for creating Stripe customer portal session
     */
    public function ajax_customer_portal() {
        check_ajax_referer('convertybot_ajax_nonce', 'nonce');

        // Get plugin instance for API URL and API key
        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key_encrypted = $options['api_key'] ?? '';

        // Decrypt API key
        $api_key = $plugin->decrypt_api_key($api_key_encrypted);

        // Call backend API
        $response = wp_remote_post($api_url . '/v1/shops/customer-portal', array(
            'method' => 'POST',
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key
            ),
            'body' => json_encode(array()),
            'timeout' => 30,
            'sslverify' => false
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if (wp_remote_retrieve_response_code($response) !== 200) {
            wp_send_json_error(array('error' => $data['error'] ?? 'Failed to create customer portal session'));
            return;
        }

        wp_send_json_success($data);
    }

    /**
     * AJAX handler for getting engagement overview
     */
    public function ajax_get_engagement_overview() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }

        // Verify nonce
        check_ajax_referer('convertybot_admin_nonce', 'nonce');

        // Get plugin instance and API credentials
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
            return;
        }

        $options = $plugin_instance->get_options();
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
            return;
        }

        try {
            $start_date = isset($_GET['startDate']) ? sanitize_text_field(wp_unslash($_GET['startDate'])) : '';
            $end_date = isset($_GET['endDate']) ? sanitize_text_field(wp_unslash($_GET['endDate'])) : '';

            // Build API request URL
            $url = $api_url . '/analytics/engagement/overview';
            $query_params = array();

            if (!empty($start_date)) {
                $query_params['startDate'] = $start_date;
            }
            if (!empty($end_date)) {
                $query_params['endDate'] = $end_date;
            }

            if (!empty($query_params)) {
                $url .= '?' . http_build_query($query_params);
            }

            // Make API request
            $response = wp_remote_get($url, array(
                'headers' => array(
                    'X-API-Key' => $options['api_key'],
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 30,
                'sslverify' => false  // Skip SSL verification for self-signed certificates
            ));

            if (is_wp_error($response)) {
                /* translators: %s: error message */
                wp_send_json_error(sprintf(esc_html__('API request failed: %1$s', 'convertybot'), $response->get_error_message()));
                return;
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            // Extract the actual data from the API response
            // API returns: { success: true, data: { overview: {...} } }
            // We want to send just: { overview: {...} }
            if (isset($data['data'])) {
                wp_send_json_success($data['data']);
            } else {
                wp_send_json_success($data);
            }

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to fetch engagement overview: %1$s', 'convertybot'), $e->getMessage()));
        }
    }

    /**
     * AJAX handler for getting engagement sessions
     */
    public function ajax_get_engagement_sessions() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }

        // Verify nonce
        check_ajax_referer('convertybot_admin_nonce', 'nonce');

        // Get plugin instance and API credentials
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
            return;
        }

        $options = $plugin_instance->get_options();
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
            return;
        }

        try {
            // Get query parameters
            // NOTE: WordPress reserves 'page' parameter, so we use 'paged' for pagination
            $params = array();
            if (isset($_GET['startDate'])) $params['startDate'] = sanitize_text_field(wp_unslash($_GET['startDate']));
            if (isset($_GET['endDate'])) $params['endDate'] = sanitize_text_field(wp_unslash($_GET['endDate']));
            if (isset($_GET['status'])) $params['status'] = sanitize_text_field(wp_unslash($_GET['status']));
            if (isset($_GET['paged'])) $params['page'] = intval($_GET['paged']); // Map 'paged' to 'page' for backend API
            if (isset($_GET['limit'])) $params['limit'] = intval($_GET['limit']);
            if (isset($_GET['minEngagement'])) $params['minEngagement'] = floatval($_GET['minEngagement']);
            if (isset($_GET['maxEngagement'])) $params['maxEngagement'] = floatval($_GET['maxEngagement']);

            // Build API request URL
            $url = $api_url . '/analytics/engagement/sessions';
            if (!empty($params)) {
                $url .= '?' . http_build_query($params);
            }

            // Make API request
            $response = wp_remote_get($url, array(
                'headers' => array(
                    'X-API-Key' => $options['api_key'],
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 30,
                'sslverify' => false  // Skip SSL verification for self-signed certificates
            ));

            if (is_wp_error($response)) {
                /* translators: %s: error message */
                wp_send_json_error(sprintf(esc_html__('API request failed: %1$s', 'convertybot'), $response->get_error_message()));
                return;
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            // Extract the actual data from the API response
            // API returns: { success: true, data: { sessions: [...], pagination: {...} } }
            // We want to send just the inner data
            if (isset($data['data'])) {
                wp_send_json_success($data['data']);
            } else {
                wp_send_json_success($data);
            }

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to fetch engagement sessions: %1$s', 'convertybot'), $e->getMessage()));
        }
    }

    /**
     * AJAX handler for getting session journey details
     */
    public function ajax_get_session_journey() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }

        // Verify nonce
        check_ajax_referer('convertybot_admin_nonce', 'nonce');

        // Get plugin instance and API credentials
        $plugin_instance = convertybot();
        if (!$plugin_instance) {
            wp_send_json_error(esc_html__('Plugin instance not available.', 'convertybot'));
            return;
        }

        $options = $plugin_instance->get_options();
        $api_url = $plugin_instance->get_api_url();

        if (empty($api_url) || empty($options['api_key'])) {
            wp_send_json_error(esc_html__('Please configure API settings first.', 'convertybot'));
            return;
        }

        try {
            $session_id = isset($_GET['sessionId']) ? sanitize_text_field(wp_unslash($_GET['sessionId'])) : '';

            if (empty($session_id)) {
                wp_send_json_error(esc_html__('Session ID is required.', 'convertybot'));
                return;
            }

            // Build API request URL
            $url = $api_url . '/analytics/engagement/sessions/' . urlencode($session_id);

            // Make API request
            $response = wp_remote_get($url, array(
                'headers' => array(
                    'X-API-Key' => $options['api_key'],
                    'Content-Type' => 'application/json'
                ),
                'timeout' => 30,
                'sslverify' => false  // Skip SSL verification for self-signed certificates
            ));

            if (is_wp_error($response)) {
                /* translators: %s: error message */
                wp_send_json_error(sprintf(esc_html__('API request failed: %1$s', 'convertybot'), $response->get_error_message()));
                return;
            }

            $body = wp_remote_retrieve_body($response);
            $data = json_decode($body, true);

            // Extract the actual data from the API response
            // API returns: { success: true, data: { session: {...}, journey: [...] } }
            // We want to send just the inner data
            if (isset($data['data'])) {
                wp_send_json_success($data['data']);
            } else {
                wp_send_json_success($data);
            }

        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(esc_html__('Failed to fetch session journey: %1$s', 'convertybot'), $e->getMessage()));
        }
    }

    /**
     * AJAX handler for getting WordPress user info by user ID
     * Used by conversation details to display proper user name
     */
    public function ajax_get_wp_user_info() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(esc_html__('Permission denied.', 'convertybot'));
            return;
        }

        // Verify nonce
        check_ajax_referer('convertybot_admin_nonce', 'nonce');

        $wp_user_id = isset($_GET['wpUserId']) ? intval($_GET['wpUserId']) : 0;

        if (empty($wp_user_id)) {
            wp_send_json_error(esc_html__('WordPress User ID is required.', 'convertybot'));
            return;
        }

        $user = get_user_by('ID', $wp_user_id);

        if (!$user) {
            wp_send_json_error(esc_html__('User not found.', 'convertybot'));
            return;
        }

        // Return user info
        wp_send_json_success(array(
            'id' => $user->ID,
            'userName' => $user->display_name,
            'userEmail' => $user->user_email,
            'firstName' => get_user_meta($user->ID, 'first_name', true),
            'lastName' => get_user_meta($user->ID, 'last_name', true),
            'userLogin' => $user->user_login,
            'displayName' => $user->display_name,
            'registered' => $user->user_registered
        ));
    }
}