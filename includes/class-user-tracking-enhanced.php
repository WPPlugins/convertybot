<?php
/**
 * Enhanced User Tracking Class
 * Comprehensive user engagement tracking with privacy compliance
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_User_Tracking_Enhanced {
    
    private static $instance = null;
    private $privacy_service;
    private $backend_api_url;
    private $tracking_enabled = true;
    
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
        $this->init_privacy_service();
        // Backend URL must include /api prefix for all routes
        $this->backend_api_url = get_option('convertybot_backend_url', 'https://api.convertybot.com/api');

        // v2.3.3 — one-time auto-repair for shops whose engagement_tracking
        // option got accidentally flipped to false by the legacy save handler
        // (pre-fix, any config save from a tab that didn't render the
        // checkbox silently unchecked it). Runs once per install.
        $this->maybe_repair_engagement_tracking();

        $this->init_hooks();
    }

    private function maybe_repair_engagement_tracking() {
        if (get_option('convertybot_engagement_tracking_repaired_v233')) {
            return; // already done
        }
        $opts = get_option('convertybot_options', array());
        if (isset($opts['engagement_tracking']) && $opts['engagement_tracking'] === false) {
            $opts['engagement_tracking'] = true;
            update_option('convertybot_options', $opts);
        }
        update_option('convertybot_engagement_tracking_repaired_v233', 1);
    }
    
    private function init_privacy_service() {
        // Initialize privacy compliance checking
        $this->privacy_service = new stdClass();
        $this->privacy_service->gdpr_enabled = get_option('convertybot_gdpr_enabled', true);
        $this->privacy_service->ccpa_enabled = get_option('convertybot_ccpa_enabled', true);
    }
    
    private function init_hooks() {
        // Enhanced AJAX hooks for comprehensive tracking
        add_action('wp_ajax_convertybot_track_session', array($this, 'handle_create_session'));
        add_action('wp_ajax_nopriv_convertybot_track_session', array($this, 'handle_create_session'));
        
        add_action('wp_ajax_convertybot_track_events_batch', array($this, 'handle_track_events_batch'));
        add_action('wp_ajax_nopriv_convertybot_track_events_batch', array($this, 'handle_track_events_batch'));
        
        add_action('wp_ajax_convertybot_track_product_interaction', array($this, 'handle_track_product_interaction'));
        add_action('wp_ajax_nopriv_convertybot_track_product_interaction', array($this, 'handle_track_product_interaction'));
        
        add_action('wp_ajax_convertybot_track_conversion', array($this, 'handle_track_conversion'));
        add_action('wp_ajax_nopriv_convertybot_track_conversion', array($this, 'handle_track_conversion'));
        
        add_action('wp_ajax_convertybot_ab_test_assignments', array($this, 'handle_ab_test_assignments'));
        add_action('wp_ajax_nopriv_convertybot_ab_test_assignments', array($this, 'handle_ab_test_assignments'));
        
        add_action('wp_ajax_convertybot_privacy_consent_status', array($this, 'handle_consent_status'));
        add_action('wp_ajax_nopriv_convertybot_privacy_consent_status', array($this, 'handle_consent_status'));
        
        add_action('wp_ajax_convertybot_realtime_start', array($this, 'handle_realtime_start'));
        add_action('wp_ajax_nopriv_convertybot_realtime_start', array($this, 'handle_realtime_start'));
        
        add_action('wp_ajax_convertybot_session_end', array($this, 'handle_session_end'));
        add_action('wp_ajax_nopriv_convertybot_session_end', array($this, 'handle_session_end'));
        
        // WordPress hooks - all script handling done in enqueue_tracking_scripts
        add_action('wp_enqueue_scripts', array($this, 'enqueue_tracking_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'output_tracking_config'), 20);
        add_action('wp_enqueue_scripts', array($this, 'output_tracking_initialization'), 30);
        
        // WooCommerce integration
        add_action('woocommerce_add_to_cart', array($this, 'track_add_to_cart'), 10, 6);
        // IMPORTANT: Only use woocommerce_thankyou hook because it runs when the customer loads
        // the order-received page, which means cookies are available in the HTTP request.
        // woocommerce_payment_complete runs in backend context without cookies.
        add_action('woocommerce_thankyou', array($this, 'track_purchase'), 10, 1);
    }
    
    public function enqueue_tracking_scripts() {
        // CRITICAL: Always load guest ID cookie script on ALL pages
        // This MUST run even if tracking is disabled to ensure purchase tracking works
        wp_enqueue_script(
            'convertybot-guest-id-cookie',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/guest-id-cookie.js',
            array(),  // No dependencies
            CONVERTYBOT_VERSION,
            false  // Load in head for maximum reliability
        );

        if (!$this->is_tracking_enabled()) {
            return;
        }

        wp_enqueue_script(
            'convertybot-engagement-sdk',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/engagement-tracking-sdk.js',
            array('convertybot-guest-id-cookie'),  // Depends on guest ID cookie
            CONVERTYBOT_VERSION,
            true
        );
        
        // Add tracking configuration
        $plugin_options = get_option('convertybot_options', array());
        $api_key = !empty($plugin_options['api_key']) ? convertybot()->decrypt_api_key($plugin_options['api_key']) : '';

        // ✅ FIX: Get userId - FIRST check if logged in, THEN fall back to guest cookie
        // This ensures logged-in users (including admins) are tracked with their user ID, not guest ID
        $user_id = null;
        $user_name = null;
        $user_email = null;

        if (is_user_logged_in() && get_current_user_id() > 0) {
            // User is logged in - use their WordPress user ID and get their details
            $current_user = wp_get_current_user();
            $user_id = 'user_' . $current_user->ID;
            $user_name = $current_user->display_name ?: $current_user->user_login;
            $user_email = $current_user->user_email;
        } elseif (isset($_COOKIE['convertybot_guest_id']) && !empty($_COOKIE['convertybot_guest_id'])) {
            // Not logged in - use guest ID from cookie
            $user_id = sanitize_text_field($_COOKIE['convertybot_guest_id']);
        }

        $site_id = $this->get_site_id();

        wp_localize_script('convertybot-engagement-sdk', 'convertyBotTrackingConfig', array(
            'apiEndpoint' => $this->backend_api_url, // Backend URL already includes /api
            'apiKey' => $api_key, // Add API key for authentication
            'trackingEnabled' => $this->is_tracking_enabled(),
            'respectDoNotTrack' => get_option('convertybot_respect_dnt', false), // Default FALSE for e-commerce analytics
            'enableCookieless' => get_option('convertybot_cookieless', true),
            'privacyCompliance' => array(
                'respectConsent' => get_option('convertybot_respect_consent', false), // Default to false to allow tracking
                'enableGDPR' => $this->privacy_service->gdpr_enabled,
                'enableCCPA' => $this->privacy_service->ccpa_enabled,
                'anonymizeIP' => get_option('convertybot_anonymize_ip', true)
            ),
            'nonce' => wp_create_nonce('convertybot_tracking'),
            'siteId' => $site_id,
            'userId' => $user_id,  // Use guest_id from cookie or WordPress user_id
            // ✅ FIX: Include user details for visitor journey display
            'userName' => $user_name,
            'userEmail' => $user_email,
            'debug' => defined('WP_DEBUG') && WP_DEBUG
        ));
    }
    
    public function output_tracking_config() {
        if (!$this->is_tracking_enabled()) {
            return;
        }

        // Output additional configuration using wp_add_inline_script
        $inline_script = 'window.convertyBotTrackingConfig = window.convertyBotTrackingConfig || {};';
        $inline_script .= 'window.convertyBotTrackingConfig.pageLoadTime = Date.now();';
        wp_add_inline_script('convertybot-guest-id-cookie', $inline_script, 'after');
    }

    public function output_tracking_initialization() {
        if (!$this->is_tracking_enabled()) {
            return;
        }

        $init_script = 'document.addEventListener("DOMContentLoaded", function() {';
        $init_script .= '    if (window.EngagementTrackingSDK && !window.convertyBotTracker) {';
        $init_script .= '        window.convertyBotTracker = new window.EngagementTrackingSDK(window.convertyBotTrackingConfig);';
        $init_script .= '    }';
        $init_script .= '});';
        wp_add_inline_script('convertybot-engagement-sdk', $init_script, 'after');
    }
    
    // Session Management
    public function handle_create_session() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $session_data = $this->sanitize_session_data($_POST);
        $response = $this->create_tracking_session($session_data);

        if ($response) {
            wp_send_json_success($response);
        } else {
            wp_send_json_error(esc_html__('Failed to create session', 'convertybot'));
        }
    }
    
    private function create_tracking_session($data) {
        $session_data = array(
            'siteId' => $this->get_site_id(),
            'userId' => get_current_user_id() ?: null,
            'sessionId' => $this->generate_session_id(),
            'userAgent' => $data['userAgent'],
            'deviceInfo' => $data['deviceInfo'],
            'referrer' => $data['referrer'],
            'url' => $data['url'],
            'ip' => $this->get_client_ip(),
            'timestamp' => current_time('c')
        );
        
        // Send to backend service
        $backend_response = $this->send_to_backend('/tracking/session', $session_data);
        
        if ($backend_response) {
            return $session_data;
        }
        
        // Fallback to local storage if backend is unavailable
        return $this->create_local_session($session_data);
    }
    
    // Event Tracking
    public function handle_track_events_batch() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        if (!$this->check_privacy_compliance()) {
            wp_send_json_error(esc_html__('Tracking not permitted', 'convertybot'));
            return;
        }

        $events_data = isset($_POST['events']) ? json_decode(sanitize_text_field(wp_unslash($_POST['events'])), true) : array();
        $session_id = isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '';
        
        $processed_events = array();
        
        foreach ($events_data as $event) {
            $processed_event = $this->process_tracking_event($event, $session_id);
            if ($processed_event) {
                $processed_events[] = $processed_event;
            }
        }
        
        // Send batch to backend
        $response = $this->send_to_backend('/tracking/events/batch', array(
            'events' => $processed_events,
            'sessionId' => $session_id,
            'timestamp' => current_time('c')
        ));
        
        if ($response) {
            wp_send_json_success(array('processed' => count($processed_events)));
        } else {
            // Store locally as fallback
            $this->store_events_locally($processed_events, $session_id);
            wp_send_json_success(array('processed' => count($processed_events), 'stored_locally' => true));
        }
    }
    
    // Product Interaction Tracking
    public function handle_track_product_interaction() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        if (!$this->check_privacy_compliance()) {
            wp_send_json_error(esc_html__('Tracking not permitted', 'convertybot'));
            return;
        }

        $interaction_data = array(
            'sessionId' => isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '',
            'siteId' => $this->get_site_id(),
            'userId' => get_current_user_id() ?: null,
            'productId' => isset($_POST['productId']) ? sanitize_text_field($_POST['productId']) : '',
            'interactionType' => isset($_POST['interactionType']) ? sanitize_text_field($_POST['interactionType']) : '',
            'value' => isset($_POST['value']) ? floatval($_POST['value']) : null,
            'timeSpent' => isset($_POST['timeSpent']) ? intval($_POST['timeSpent']) : null,
            'scrollDepth' => isset($_POST['scrollDepth']) ? intval($_POST['scrollDepth']) : null,
            'source' => isset($_POST['source']) ? sanitize_text_field($_POST['source']) : '',
            'medium' => isset($_POST['medium']) ? sanitize_text_field($_POST['medium']) : '',
            'campaign' => isset($_POST['campaign']) ? sanitize_text_field($_POST['campaign']) : '',
            'timestamp' => current_time('c'),
            'metadata' => isset($_POST['metadata']) ? $this->sanitize_metadata($_POST['metadata']) : array()
        );
        
        $response = $this->send_to_backend('/tracking/product-interaction', $interaction_data);
        
        if ($response) {
            wp_send_json_success();
        } else {
            // Store locally as fallback
            $this->store_product_interaction_locally($interaction_data);
            wp_send_json_success(array('stored_locally' => true));
        }
    }
    
    // Conversion Tracking
    public function handle_track_conversion() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        if (!$this->check_privacy_compliance()) {
            wp_send_json_error(esc_html__('Tracking not permitted', 'convertybot'));
            return;
        }

        $conversion_data = array(
            'sessionId' => isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '',
            'siteId' => $this->get_site_id(),
            'userId' => get_current_user_id() ?: null,
            'conversionType' => isset($_POST['type']) ? sanitize_text_field($_POST['type']) : '',
            'conversionValue' => isset($_POST['value']) ? floatval($_POST['value']) : 0,
            'orderId' => isset($_POST['orderId']) ? sanitize_text_field($_POST['orderId']) : '',
            'productIds' => isset($_POST['productIds']) ? array_map('sanitize_text_field', $_POST['productIds']) : array(),
            'couponCode' => isset($_POST['couponCode']) ? sanitize_text_field($_POST['couponCode']) : '',
            'timestamp' => current_time('c')
        );
        
        $response = $this->send_to_backend('/tracking/conversion', $conversion_data);
        
        if ($response) {
            wp_send_json_success();
        } else {
            wp_send_json_error(esc_html__('Failed to track conversion', 'convertybot'));
        }
    }

    // A/B Testing
    public function handle_ab_test_assignments() {
        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $assignment_data = array(
            'sessionId' => isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '',
            'siteId' => isset($_POST['siteId']) ? sanitize_text_field($_POST['siteId']) : '',
            'userId' => get_current_user_id() ?: null
        );
        
        $response = $this->send_to_backend('/ab-tests/assignments', $assignment_data);
        
        if ($response) {
            wp_send_json_success($response);
        } else {
            wp_send_json_success(array()); // Return empty assignments if backend unavailable
        }
    }
    
    // Privacy Compliance
    public function handle_consent_status() {
        $consent_status = $this->get_user_consent_status();
        wp_send_json_success($consent_status);
    }
    
    private function get_user_consent_status() {
        // Check for GDPR/CCPA consent status
        $consent_data = array(
            'consentGiven' => $this->has_user_consent(),
            'consentDetails' => array(
                'essential' => true, // Always true for essential functionality
                'functional' => $this->has_functional_consent(),
                'analytics' => $this->has_analytics_consent(),
                'marketing' => $this->has_marketing_consent(),
                'personalization' => $this->has_personalization_consent(),
                'advertising' => $this->has_advertising_consent()
            ),
            'consentTimestamp' => get_user_meta(get_current_user_id(), 'convertybot_consent_timestamp', true),
            'privacyPolicyVersion' => get_option('convertybot_privacy_policy_version', '1.0.0'),
            'jurisdiction' => $this->get_user_jurisdiction()
        );
        
        return $consent_data;
    }
    
    // Real-time Tracking
    public function handle_realtime_start() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $realtime_data = array(
            'sessionId' => isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '',
            'userId' => get_current_user_id() ?: null,
            'timestamp' => current_time('c')
        );
        
        $response = $this->send_to_backend('/tracking/realtime/start', $realtime_data);
        wp_send_json_success($response);
    }
    
    public function handle_session_end() {
        // Check if tracking is enabled
        if (!$this->is_tracking_enabled()) {
            wp_send_json_error(esc_html__('Tracking is disabled', 'convertybot'));
            return;
        }

        // Verify nonce for security - phpcs:ignore WordPress.Security.NonceVerification.Missing
        if (!check_ajax_referer('convertybot_tracking', 'nonce', false)) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $session_data = array(
            'sessionId' => isset($_POST['sessionId']) ? sanitize_text_field($_POST['sessionId']) : '',
            'endTime' => current_time('c'),
            'finalUrl' => isset($_POST['finalUrl']) ? sanitize_url($_POST['finalUrl']) : ''
        );
        
        $response = $this->send_to_backend('/tracking/session/end', $session_data);
        wp_send_json_success($response);
    }
    
    // WooCommerce Integration
    public function track_add_to_cart($cart_item_key, $product_id, $quantity, $variation_id, $variation, $cart_item_data) {
        if (!$this->is_tracking_enabled() || !$this->check_privacy_compliance()) {
            return;
        }
        
        $product = wc_get_product($product_id);
        $session_id = $this->get_current_session_id();
        
        if ($session_id && $product) {
            $this->send_to_backend('/tracking/product-interaction', array(
                'sessionId' => $session_id,
                'siteId' => $this->get_site_id(),
                'userId' => get_current_user_id() ?: null,
                'productId' => $product_id,
                'interactionType' => 'add_to_cart',
                'value' => $product->get_price() * $quantity,
                'quantity' => $quantity,
                'timestamp' => current_time('c')
            ));
        }
    }
    
    public function track_purchase($order_id) {
        try {
            $tracking_enabled = $this->is_tracking_enabled();
            $privacy_ok = $this->check_privacy_compliance();

            if (!$tracking_enabled || !$privacy_ok) {
                return;
            }

            // IMPORTANT: Validate order_id and get order object
            if (empty($order_id) || !is_numeric($order_id)) {
                return;
            }

            $order = wc_get_order($order_id);

            if (!$order) {
                return;
            }

            // IMPORTANT: Prevent duplicate tracking if hook fires multiple times
            $tracking_key = 'convertybot_tracked_order_' . $order_id;
            if (get_transient($tracking_key)) {
                return;
            }

            // Get session ID (may be null)
            $session_id = $this->get_current_session_id();

            // Get user ID or customer ID
            $user_id = get_current_user_id();
            $customer_id = $order->get_customer_id();

            // Determine user identifier (guest ID, user ID, or customer ID)
            $user_identifier = null;

            // Try to get guest_id from localStorage via cookie (if frontend sets it)
            if (isset($_COOKIE['convertybot_guest_id']) && !empty($_COOKIE['convertybot_guest_id'])) {
                $user_identifier = sanitize_text_field($_COOKIE['convertybot_guest_id']);
            }
            // Otherwise use WordPress user ID
            elseif ($user_id && $user_id > 0) {
                $user_identifier = 'user_' . $user_id;
            }
            // Otherwise use WooCommerce customer ID (MUST be valid integer > 0)
            elseif ($customer_id && is_numeric($customer_id) && intval($customer_id) > 0) {
                $user_identifier = 'customer_' . intval($customer_id);
            }
            // Last resort: create unique guest ID from order
            else {
                // Create a persistent guest identifier from order data
                $billing_email = $order->get_billing_email();
                if ($billing_email) {
                    // Use email hash as guest identifier (persistent across orders)
                    $user_identifier = 'guest_email_' . substr(md5($billing_email), 0, 16);
                } else {
                    // Ultimate fallback: order-based identifier
                    $user_identifier = 'guest_order_' . $order_id;
                }
            }

            // Build product IDs array
            $product_ids = array();
            foreach ($order->get_items() as $item) {
                $product_ids[] = $item->get_product_id();
            }

            // Ensure all required fields have valid values (never NULL or empty)
            // v2.3.3 — also pass billing_email so the backend can fire
            // visitor.identified to Klaviyo/Mailchimp (contact CRM upsert)
            // alongside chat.converted. Without this, marketing automation
            // had no way to match the order to a real shopper profile.
            $billing_email = $order->get_billing_email();
            $billing_first = $order->get_billing_first_name();
            $billing_last  = $order->get_billing_last_name();
            $billing_phone = $order->get_billing_phone();
            // v2.3.3 — forward the order's ACTUAL currency (respects
            // per-order currency on multi-currency stores) rather than
            // letting the backend infer shop-level currency.
            $order_currency = method_exists($order, 'get_currency') ? $order->get_currency() : '';
            $conversion_data = array(
                'sessionId' => $session_id, // May be null, backend handles it
                'siteId' => $this->get_site_id(),
                'userId' => $user_identifier, // Always set (validated above)
                'orderId' => (string)$order_id, // Guaranteed valid from validation above
                'customerId' => ($customer_id && is_numeric($customer_id)) ? (int)$customer_id : 0,
                'conversionValue' => floatval($order->get_total()),
                'productIds' => $product_ids,
                'productCount' => count($product_ids),
                'couponCode' => implode(',', $order->get_coupon_codes()),
                'paymentMethod' => $order->get_payment_method() ? $order->get_payment_method() : 'unknown',
                'customerEmail' => $billing_email ? $billing_email : '',
                'customerFirstName' => $billing_first ? $billing_first : '',
                'customerLastName'  => $billing_last  ? $billing_last  : '',
                'customerPhone'     => $billing_phone ? $billing_phone : '',
                'currency'          => $order_currency ? $order_currency : '',
                'timestamp' => current_time('c')
            );

            // Use non-blocking mode to not delay thank you page loading
            $this->send_to_backend('/tracking/conversion', $conversion_data, false);

            // Mark as tracked immediately (we fired the request, even if non-blocking)
            set_transient($tracking_key, true, HOUR_IN_SECONDS);

        } catch (Exception $e) {
            error_log('ConvertyBot enhanced tracking error: ' . $e->getMessage());
        } catch (Error $e) {
            error_log('ConvertyBot enhanced tracking error: ' . $e->getMessage());
        }
    }
    
    // Utility Methods
    private function verify_nonce() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        return wp_verify_nonce($nonce, 'convertybot_tracking');
    }
    
    private function is_tracking_enabled() {
        // Check the engagement_tracking option from convertybot_options
        $options = get_option('convertybot_options', array());
        $engagement_tracking = isset($options['engagement_tracking']) ? $options['engagement_tracking'] : true;
        return $this->tracking_enabled && $engagement_tracking;
    }
    
    private function check_privacy_compliance() {
        // Check various privacy compliance requirements
        if (!$this->has_analytics_consent()) {
            return false;
        }
        
        // Check Do Not Track header
        if (get_option('convertybot_respect_dnt', true) &&
            isset($_SERVER['HTTP_DNT']) && sanitize_text_field(wp_unslash($_SERVER['HTTP_DNT'])) === '1') {
            return false;
        }
        
        return true;
    }
    
    private function get_site_id() {
        return get_option('convertybot_site_id', get_bloginfo('url'));
    }
    
    private function generate_session_id() {
        return 'sess_' . wp_generate_uuid4();
    }
    
    private function get_client_ip() {
        $ip_keys = array('HTTP_CF_CONNECTING_IP', 'HTTP_CLIENT_IP', 'HTTP_X_FORWARDED_FOR', 'REMOTE_ADDR');
        foreach ($ip_keys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = sanitize_text_field(wp_unslash($_SERVER[$key]));
                // Anonymize IP if required
                if (get_option('convertybot_anonymize_ip', true)) {
                    $ip = $this->anonymize_ip($ip);
                }
                return $ip;
            }
        }
        return '0.0.0.0';
    }
    
    private function anonymize_ip($ip) {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return preg_replace('/\.\d+$/', '.0', $ip);
        } elseif (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return preg_replace('/:[^:]+:[^:]+$/', ':0:0', $ip);
        }
        return $ip;
    }
    
    private function send_to_backend($endpoint, $data, $blocking = true) {
        $url = $this->backend_api_url . $endpoint;

        // Get API key from correct option and decrypt it
        $plugin_options = get_option('convertybot_options', array());
        $encrypted_api_key = !empty($plugin_options['api_key']) ? $plugin_options['api_key'] : '';

        // Decrypt the API key if it's encrypted
        $api_key = !empty($encrypted_api_key) ? $this->decrypt_api_key($encrypted_api_key) : '';

        $response = wp_remote_post($url, array(
            'body' => wp_json_encode($data),
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-Site-ID' => $this->get_site_id(),
                'X-API-Key' => $api_key  // Use X-API-Key header like other parts of plugin
            ),
            'timeout' => 10,
            'blocking' => $blocking, // Can be non-blocking for checkout performance
            'sslverify' => false // Allow self-signed certificates
        ));

        if (!$blocking) {
            return true; // Non-blocking requests always return true
        }

        if (is_wp_error($response)) {
            return false;
        }

        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);

        if ($response_code !== 200) {
            return false;
        }

        return json_decode($response_body, true);
    }

    /**
     * Decrypt API key using WordPress salt (same as main plugin)
     */
    private function decrypt_api_key($encrypted_api_key) {
        if (empty($encrypted_api_key)) {
            return $encrypted_api_key;
        }

        // Check if it looks like encrypted data
        if (strpos($encrypted_api_key, 'sk_live_') === 0) {
            // Already decrypted
            return $encrypted_api_key;
        }

        try {
            $key = wp_salt('auth');
            $method = 'AES-256-CBC';

            // Decode base64
            $data = base64_decode($encrypted_api_key);
            if ($data === false) {
                return $encrypted_api_key; // Return as-is if decode fails
            }

            // Extract IV and encrypted data
            $iv_length = openssl_cipher_iv_length($method);
            $iv = substr($data, 0, $iv_length);
            $encrypted = substr($data, $iv_length);

            // Decrypt
            $decrypted = openssl_decrypt($encrypted, $method, $key, 0, $iv);

            return $decrypted !== false ? $decrypted : $encrypted_api_key;

        } catch (Exception $e) {
            return $encrypted_api_key; // Return as-is if decryption fails
        }
    }

    private function sanitize_session_data($data) {
        return array(
            'userAgent' => sanitize_text_field($data['userAgent'] ?? ''),
            'deviceInfo' => $this->sanitize_metadata($data['deviceInfo'] ?? array()),
            'referrer' => sanitize_url($data['referrer'] ?? ''),
            'url' => sanitize_url($data['url'] ?? '')
        );
    }
    
    private function sanitize_metadata($metadata) {
        if (!is_array($metadata)) {
            return array();
        }
        
        $sanitized = array();
        foreach ($metadata as $key => $value) {
            $clean_key = sanitize_key($key);
            if (is_string($value)) {
                $sanitized[$clean_key] = sanitize_text_field($value);
            } elseif (is_numeric($value)) {
                $sanitized[$clean_key] = floatval($value);
            } elseif (is_bool($value)) {
                $sanitized[$clean_key] = (bool) $value;
            } elseif (is_array($value)) {
                $sanitized[$clean_key] = $this->sanitize_metadata($value);
            }
        }
        
        return $sanitized;
    }
    
    private function process_tracking_event($event, $session_id) {
        // Add session context and sanitize event data
        $processed_event = array(
            'id' => sanitize_text_field($event['id'] ?? ''),
            'sessionId' => $session_id,
            'siteId' => $this->get_site_id(),
            'userId' => get_current_user_id() ?: null,
            'eventType' => sanitize_text_field($event['type'] ?? ''),
            'timestamp' => sanitize_text_field($event['timestamp'] ?? current_time('c')),
            'metadata' => $this->sanitize_metadata($event['metadata'] ?? array())
        );
        
        // Add coordinates if present
        if (isset($event['coordinates'])) {
            $processed_event['coordinates'] = array(
                'x' => intval($event['coordinates']['x'] ?? 0),
                'y' => intval($event['coordinates']['y'] ?? 0)
            );
        }
        
        // Add scroll position if present
        if (isset($event['scrollPosition'])) {
            $processed_event['scrollPosition'] = array(
                'x' => intval($event['scrollPosition']['x'] ?? 0),
                'y' => intval($event['scrollPosition']['y'] ?? 0),
                'percentage' => intval($event['scrollPosition']['percentage'] ?? 0)
            );
        }
        
        return $processed_event;
    }
    
    private function get_current_session_id() {
        // v2.3.3 — check every cookie name the frontend might use.
        // tracking.js reads `convertybot_session_id`; some builds write
        // `convertybot_session` directly (as the id string); the engagement
        // SDK stores a JSON blob under `convertybot_session` in cookies too.
        // Without this fallback, the thank-you page server-side sees no
        // sessionId, which breaks ChatSession conversion attribution.
        $candidates = array('convertybot_session_id', 'convertybot_session');
        foreach ($candidates as $name) {
            if (empty($_COOKIE[$name])) continue;
            $raw = sanitize_text_field(wp_unslash($_COOKIE[$name]));
            if (!$raw) continue;
            // Either a bare id string or a JSON blob containing `sessionId`.
            if (strpos($raw, '{') === 0) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded) && !empty($decoded['sessionId'])) {
                    return sanitize_text_field($decoded['sessionId']);
                }
                continue;
            }
            return $raw;
        }
        return null;
    }
    
    // Privacy Consent Methods

    /**
     * Check if cookie consent banner is enabled
     * When disabled, we use implied consent for tracking
     */
    private function is_consent_banner_enabled() {
        $options = get_option('convertybot_options', array());
        return isset($options['show_cookie_consent']) && $options['show_cookie_consent'] === true;
    }

    private function has_user_consent() {
        // If banner is disabled, use implied consent
        if (!$this->is_consent_banner_enabled()) {
            return true;
        }

        // Check cookie first (for guests)
        if (isset($_COOKIE['convertybot_consent'])) {
            $consent_data = json_decode(sanitize_text_field(wp_unslash($_COOKIE['convertybot_consent'])), true);
            if (is_array($consent_data) && !empty($consent_data)) {
                return true; // They made a choice
            }
        }

        // For logged-in users, check user meta
        return get_user_meta(get_current_user_id(), 'convertybot_consent', true) === 'yes';
    }

    private function has_functional_consent() {
        // If banner is disabled, use implied consent
        if (!$this->is_consent_banner_enabled()) {
            return true;
        }
        return get_user_meta(get_current_user_id(), 'convertybot_functional_consent', true) !== 'no';
    }

    private function has_analytics_consent() {
        // If banner is disabled, use implied consent (automatic tracking)
        if (!$this->is_consent_banner_enabled()) {
            return true;
        }

        // Check cookie consent first (for guests)
        if (isset($_COOKIE['convertybot_consent'])) {
            $consent_data = json_decode(sanitize_text_field(wp_unslash($_COOKIE['convertybot_consent'])), true);
            if (is_array($consent_data) && isset($consent_data['analytics'])) {
                return $consent_data['analytics'] === true;
            }
        }

        // For guests without cookie, deny tracking when banner is enabled but not yet accepted
        if (!is_user_logged_in()) {
            return false; // Must accept banner first
        }

        // For logged-in users, check their consent preference
        $consent = get_user_meta(get_current_user_id(), 'convertybot_analytics_consent', true);
        return empty($consent) || $consent === 'yes';
    }
    
    private function has_marketing_consent() {
        return get_user_meta(get_current_user_id(), 'convertybot_marketing_consent', true) === 'yes';
    }
    
    private function has_personalization_consent() {
        return get_user_meta(get_current_user_id(), 'convertybot_personalization_consent', true) === 'yes';
    }
    
    private function has_advertising_consent() {
        return get_user_meta(get_current_user_id(), 'convertybot_advertising_consent', true) === 'yes';
    }
    
    private function get_user_jurisdiction() {
        // Simple IP-based jurisdiction detection (in production, use a proper geolocation service)
        $ip = $this->get_client_ip();

        // This is a simplified example - in production you'd use a geolocation service
        $accept_language = isset($_SERVER['HTTP_ACCEPT_LANGUAGE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT_LANGUAGE'])) : '';
        if (strpos($accept_language, 'en-US') !== false) {
            return 'US'; // CCPA
        }

        return 'EU'; // GDPR default
    }
    
    // Fallback local storage methods
    private function create_local_session($session_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_sessions_enhanced';
        
        $result = $wpdb->insert(
            $table,
            array(
                'session_id' => $session_data['sessionId'],
                'user_id' => $session_data['userId'],
                'site_id' => $session_data['siteId'],
                'user_agent' => $session_data['userAgent'],
                'device_info' => json_encode($session_data['deviceInfo']),
                'ip_address' => $session_data['ip'],
                'started_at' => current_time('mysql'),
                'last_activity' => current_time('mysql'),
                'is_active' => 1
            ),
            array('%s', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%d')
        );
        
        return $result ? $session_data : false;
    }
    
    private function store_events_locally($events, $session_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_events_enhanced';
        
        foreach ($events as $event) {
            $wpdb->insert(
                $table,
                array(
                    'event_id' => $event['id'],
                    'session_id' => $session_id,
                    'event_type' => $event['eventType'],
                    'event_data' => json_encode($event),
                    'timestamp' => current_time('mysql')
                ),
                array('%s', '%s', '%s', '%s', '%s')
            );
        }
    }
    
    private function store_product_interaction_locally($interaction_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_product_interactions_enhanced';
        
        $wpdb->insert(
            $table,
            array(
                'session_id' => $interaction_data['sessionId'],
                'product_id' => $interaction_data['productId'],
                'interaction_type' => $interaction_data['interactionType'],
                'interaction_value' => $interaction_data['value'],
                'interaction_data' => json_encode($interaction_data),
                'timestamp' => current_time('mysql')
            ),
            array('%s', '%s', '%s', '%f', '%s', '%s')
        );
    }
}