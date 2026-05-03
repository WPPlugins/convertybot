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
        
        // Subscription/Payment AJAX handlers (legacy — kept for BC)
        add_action('wp_ajax_convertybot_create_checkout', array($this, 'ajax_create_checkout'));
        add_action('wp_ajax_convertybot_customer_portal', array($this, 'ajax_customer_portal'));

        // V2 Subscription AJAX handlers — hit /api/merchant/* endpoints
        add_action('wp_ajax_convertybot_get_plan', array($this, 'ajax_get_plan'));
        // v2.3.3 — Developer tab: public-API activity log feed
        add_action('wp_ajax_convertybot_public_api_log', array($this, 'ajax_public_api_log'));
        add_action('wp_ajax_convertybot_get_usage', array($this, 'ajax_get_usage'));
        add_action('wp_ajax_convertybot_merchant_checkout', array($this, 'ajax_merchant_checkout'));
        add_action('wp_ajax_convertybot_merchant_portal', array($this, 'ajax_merchant_portal'));
        // Lightweight feature-flag fetch used by configuration.php to gate fields client-side.
        add_action('wp_ajax_convertybot_get_plan_features', array($this, 'ajax_get_plan_features'));
        add_action('wp_ajax_convertybot_save_strategies', array($this, 'ajax_save_strategies'));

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

        // Integrations (Klaviyo, Mailchimp, …) — 2.2.0
        add_action('wp_ajax_convertybot_integrations_list',       array($this, 'ajax_integrations_list'));
        add_action('wp_ajax_convertybot_integration_connect',     array($this, 'ajax_integration_connect'));
        add_action('wp_ajax_convertybot_integration_disconnect',  array($this, 'ajax_integration_disconnect'));
        add_action('wp_ajax_convertybot_integration_audiences',   array($this, 'ajax_integration_audiences'));
        add_action('wp_ajax_convertybot_integration_configure',   array($this, 'ajax_integration_configure'));
        // Observability (activity log, sample payloads, send-test) — 2.2.1
        add_action('wp_ajax_convertybot_integration_activity',    array($this, 'ajax_integration_activity'));
        add_action('wp_ajax_convertybot_integration_samples',     array($this, 'ajax_integration_samples'));
        add_action('wp_ajax_convertybot_integration_test',        array($this, 'ajax_integration_test'));
    }
    
    /**
     * v2.3.0 — Derive the export-gate state passed to every admin page that
     * has client-side export buttons (analytics, visitor journeys). Answers
     * the question: "is this admin even allowed to export data right now?"
     *
     * Source of truth is the cached plan snapshot in transient
     * `convertybot_plan_snapshot` (populated by class-frontend's widget
     * check and the ajax_get_plan call). If the snapshot is missing we
     * fetch it on demand — cheap since it's one request per pageload.
     *
     * Fail-open: if the API is unreachable or the snapshot is malformed,
     * we let the export go through rather than blocking a legitimate paying
     * customer over a transient backend hiccup. Backend `requireFeature`
     * gates are the hard line — this client check is UX polish so the
     * user doesn't sit through a failed export to learn their plan can't
     * do it.
     *
     * @return array { allowed: bool, reason: string, upgradeUrl: string, messages: array }
     */

    /**
     * v2.3.3 — AJAX proxy → GET /api/merchant/public-api-log. Feeds the
     * Developer tab's "API call history" panel. Forwards query args
     * (limit, offset, status, path, sinceIso) verbatim.
     */
    public function ajax_public_api_log() {
        check_ajax_referer('convertybot_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        if (!$plugin) { wp_send_json_error(array('error' => 'plugin_unavailable')); return; }

        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options', array());
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');
        if (empty($api_url) || empty($api_key)) {
            wp_send_json_error(array('error' => 'api_not_configured'));
            return;
        }

        $params = array();
        foreach (array('limit', 'offset', 'status', 'path', 'sinceIso') as $k) {
            if (isset($_GET[$k]) && $_GET[$k] !== '') {
                $params[$k] = sanitize_text_field(wp_unslash($_GET[$k]));
            }
        }
        $qs = !empty($params) ? '?' . http_build_query($params) : '';

        $response = wp_remote_get($api_url . '/merchant/public-api-log' . $qs, array(
            'headers'   => array('X-API-Key' => $api_key),
            'timeout'   => 10,
            'sslverify' => false,
        ));
        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200) {
            wp_send_json_error(array(
                'error'  => isset($body['error']) ? $body['error'] : 'fetch_failed',
                'status' => $code,
            ));
            return;
        }
        wp_send_json_success($body);
    }

    /**
     * v2.3.3 — push the merchant's public API token + CORS allowlist to
     * the ConvertyBot backend. The backend's /api/public/* router looks
     * up the shop by `publicApiToken`, so without this sync the token is
     * unrecognised even if it's stored locally. Best-effort: failure
     * here just means the merchant's external apps will see a 401 until
     * the next save retries.
     */
    private function sync_public_api_token_to_backend($token, $allowed_origins) {
        $plugin = function_exists('convertybot') ? convertybot() : null;
        if (!$plugin) return;

        $api_url = method_exists($plugin, 'get_api_url') ? $plugin->get_api_url() : '';
        $opts = get_option('convertybot_options', array());
        $raw_key = isset($opts['api_key']) ? $opts['api_key'] : '';
        $api_key = method_exists($plugin, 'decrypt_api_key')
            ? $plugin->decrypt_api_key($raw_key) : $raw_key;
        if (empty($api_url) || empty($api_key)) return;

        wp_remote_post($api_url . '/merchant/api-token', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key'    => $api_key,
            ),
            'body' => wp_json_encode(array(
                'token'          => (string) $token,
                'allowedOrigins' => is_array($allowed_origins) ? array_values($allowed_origins) : array(),
            )),
            'timeout'   => 10,
            'sslverify' => false,
            'blocking'  => false, // fire-and-forget
        ));
    }

    private function get_export_gate_data() {
        $subscription_url = admin_url('admin.php?page=convertybot-subscription');

        $default_allow = array(
            'allowed'    => true,
            'reason'     => '',
            'upgradeUrl' => $subscription_url,
            'messages'   => array(
                'inactive'   => __('Your subscription is inactive. Reactivate your plan to export analytics.', 'convertybot'),
                'no_feature' => __('Data export is available on Pro and Business plans. Upgrade to unlock.', 'convertybot'),
                'upgradeCta' => __('Manage subscription', 'convertybot'),
            ),
        );

        // v2.3.1 — always fetch a fresh snapshot for the gate. The transient
        // cache is fine for the widget's per-pageview check (5-min staleness
        // ≈ tolerable), but for the analytics admin pages it's too long: a
        // merchant who cancels via Stripe Portal and refreshes the admin page
        // would still see Export allowed for up to 5 minutes. One extra
        // /merchant/plan call per page load is a cheap price for correctness.
        // We still update the transient so the widget-hide path benefits
        // from the same fresh data without re-fetching.
        $plugin = function_exists('convertybot') ? convertybot() : null;
        if (!$plugin) return $default_allow;

        $options = get_option('convertybot_options', array());
        $raw_key = isset($options['api_key']) ? $options['api_key'] : '';
        $api_key = method_exists($plugin, 'decrypt_api_key')
            ? $plugin->decrypt_api_key($raw_key) : $raw_key;
        if (empty($api_key)) return $default_allow;

        $api_url = method_exists($plugin, 'get_api_url') ? $plugin->get_api_url() : '';
        if (empty($api_url)) return $default_allow;

        $response = wp_remote_get($api_url . '/merchant/plan', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key'    => $api_key,
            ),
            'timeout'   => 5,
            'sslverify' => false,
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            // Network / backend hiccup — fall back to the cached snapshot if
            // we have one, otherwise fail open so a temporary outage doesn't
            // lock out a legitimate paying customer.
            $snapshot = get_transient('convertybot_plan_snapshot');
            if (!is_array($snapshot)) return $default_allow;
        } else {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            $snapshot = is_array($body) && isset($body['plan']) && is_array($body['plan']) ? $body['plan'] : null;
            if (!$snapshot) {
                return $default_allow;
            }
            set_transient('convertybot_plan_snapshot', $snapshot, 60);
        }

        // --- Gate rule 1: subscription must be active --------------------
        $status   = isset($snapshot['status']) ? strtolower((string) $snapshot['status']) : '';
        $inactive = array('canceled', 'cancelled', 'expired');
        $is_active_explicit = isset($snapshot['isActive']) ? (bool) $snapshot['isActive'] : true;
        if (in_array($status, $inactive, true) || !$is_active_explicit) {
            return array(
                'allowed'    => false,
                'reason'     => 'inactive',
                'upgradeUrl' => $subscription_url,
                'messages'   => $default_allow['messages'],
            );
        }

        // --- Gate rule 2: plan must have the `export` feature flag -------
        $features = isset($snapshot['features']) && is_array($snapshot['features']) ? $snapshot['features'] : array();
        $export_enabled = array_key_exists('export', $features)
            ? (bool) $features['export']
            : true; // unknown → fail open
        if (!$export_enabled) {
            return array(
                'allowed'    => false,
                'reason'     => 'no_feature',
                'upgradeUrl' => $subscription_url,
                'messages'   => $default_allow['messages'],
            );
        }

        return $default_allow;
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

        // Integrations submenu — added in 2.2.0
        add_submenu_page(
            'convertybot',
            __('Integrations', 'convertybot'),
            __('Integrations', 'convertybot'),
            'manage_options',
            'convertybot-integrations',
            array($this, 'integrations_page')
        );
    }

    /**
     * Render the integrations admin page (2.2.0).
     */
    public function integrations_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have permission to access this page.', 'convertybot'));
        }
        $template = CONVERTYBOT_PLUGIN_PATH . 'templates/admin/integrations.php';
        if (file_exists($template)) {
            include $template;
        } else {
            echo '<div class="wrap"><h1>' . esc_html__('Integrations', 'convertybot') . '</h1><p>' .
                 esc_html__('Template missing.', 'convertybot') . '</p></div>';
        }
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

        // V2: enabled_strategies — whitelist against the 7 known strategies.
        if (isset($options['enabled_strategies']) && is_array($options['enabled_strategies'])) {
            $allowed = array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz');
            $sanitized['enabled_strategies'] = array_values(array_intersect(
                array_map('sanitize_text_field', $options['enabled_strategies']),
                $allowed
            ));
            if (empty($sanitized['enabled_strategies'])) {
                $sanitized['enabled_strategies'] = array('ghost');
            }

            // v2.3.3 — hard-stop legacy options-save path when subscription
            // is inactive. The admin-configuration.js UI already disables
            // toggles client-side, but a determined user POSTing to
            // options.php directly would bypass it. Read the cached plan
            // snapshot (populated by /merchant/plan calls) to see if the
            // shop is active. If inactive, drop strategy edits and keep
            // the existing value — parallels the backend's
            // requireActiveSubscription() guard on /merchant/strategies.
            $snapshot = get_transient('convertybot_plan_snapshot');
            if (is_array($snapshot)) {
                $status = isset($snapshot['status']) ? strtolower((string) $snapshot['status']) : '';
                $is_active_explicit = isset($snapshot['isActive']) ? (bool) $snapshot['isActive'] : true;
                $inactive = in_array($status, array('canceled', 'cancelled', 'expired'), true) || !$is_active_explicit;
                if ($inactive) {
                    // Keep whatever was previously saved; do not persist the new edit.
                    $existing = get_option('convertybot_options', array());
                    $sanitized['enabled_strategies'] = isset($existing['enabled_strategies']) && is_array($existing['enabled_strategies'])
                        ? $existing['enabled_strategies']
                        : array('ghost');
                }
            }

            // v2.3.3 — single-strategy enforcement. The client-side UI already
            // behaves as radio buttons (one selection at a time), but reject
            // any hand-crafted multi-strategy POST server-side too. If the
            // merchant ticked multiple, pick the highest-priority one and
            // drop the rest.
            if (count($sanitized['enabled_strategies']) > 1) {
                $priority = array('blitz', 'closer', 'hunter', 'advisor', 'guide', 'host', 'ghost');
                foreach ($priority as $slug) {
                    if (in_array($slug, $sanitized['enabled_strategies'], true)) {
                        $sanitized['enabled_strategies'] = array($slug);
                        break;
                    }
                }
            }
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
                // v2.3.0 — gate for the client-side CSV export button.
                wp_localize_script(
                    'convertybot-visitor-journeys-js',
                    'convertyBotExportGate',
                    $this->get_export_gate_data()
                );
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
                // v2.3.0 — gate for client-side CSV/PDF downloads (exportProductData,
                // exportAllProducts, exportChartData, exportAnalyticsReport). The
                // JS checks `window.convertyBotExportGate.allowed` before generating
                // the file; backend endpoints also enforce via requireFeature('export').
                wp_localize_script(
                    'convertybot-admin-analytics-dashboard',
                    'convertyBotExportGate',
                    $this->get_export_gate_data()
                );
            }

            // Enqueue configuration page styles and scripts
            if ($hook === 'ai-chatbot_page_convertybot-config') {
                wp_enqueue_style('convertybot-admin-configuration', CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-configuration.css', array(), CONVERTYBOT_VERSION);
                wp_enqueue_script('convertybot-admin-configuration', CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-configuration.js', array('jquery', 'convertybot-admin-js'), CONVERTYBOT_VERSION, true);
                // v2.3.3 — WP Media Library for custom-branding image pickers.
                wp_enqueue_media();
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

        // v2.3.3 — eagerly populate the plan snapshot before rendering so
        // the dashboard's usage cards + stats show real numbers on the
        // very first visit instead of placeholders. Cheap: one call to
        // /merchant/plan, piggybacking on the same 60-second transient
        // used by the storefront widget. Swallows errors — if the API is
        // unreachable the template still renders with zeros + a
        // "Backend API: Not reachable" status pill.
        $this->get_export_gate_data();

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
        // v2.3.3 — eagerly refresh the cached plan snapshot before rendering
        // so the server-rendered plan-gated UI (custom-branding pickers,
        // status rows, locked overlays) reflects the LIVE plan from the
        // backend rather than the stale `subscription_tier` WP option that
        // never gets resynced after a Stripe-side change.
        $this->get_export_gate_data();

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

            // v2.3.3 — when the full configuration form is submitted (marked
            // by `convertybot_form_complete=1`), apply unified checkbox
            // semantics to every boolean: present in POST → true,
            // absent → false. Without this marker we keep the old
            // "preserve on absence" semantics so partial AJAX slices
            // (a single tab, a single field) don't silently wipe other
            // checkboxes.
            $form_complete = isset($_POST['convertybot_form_complete']);
            $all_boolean_keys = array(
                'chatbot_enabled', 'auto_open', 'engagement_tracking', 'show_cookie_consent',
                'sound_enabled', 'show_timestamps', 'show_typing_indicator', 'conversation_persistence',
                'emoji_reactions', 'show_online_status', 'response_suggestions',
            );
            if ($form_complete) {
                foreach ($all_boolean_keys as $bk) {
                    $options[$bk] = isset($_POST[$bk]) && (string) $_POST[$bk] !== '' && $_POST[$bk] !== '0';
                }
            }

            // Non-boolean fields below: only update when present (preserve
            // on absence, since a missing text field shouldn't be cleared).
            if (!$form_complete && isset($_POST['chatbot_enabled'])) {
                $options['chatbot_enabled'] = (bool) $_POST['chatbot_enabled'];
            }

            if (!$form_complete && isset($_POST['auto_open'])) {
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

            if (!$form_complete && isset($_POST['sound_enabled'])) {
                $options['sound_enabled'] = (bool) $_POST['sound_enabled'];
            }

            if (isset($_POST['sound_volume'])) {
                $options['sound_volume'] = floatval($_POST['sound_volume']);
            }

            if (!$form_complete && isset($_POST['show_timestamps'])) {
                $options['show_timestamps'] = (bool) $_POST['show_timestamps'];
            }

            if (!$form_complete && isset($_POST['show_typing_indicator'])) {
                $options['show_typing_indicator'] = (bool) $_POST['show_typing_indicator'];
            }

            if (!$form_complete && isset($_POST['conversation_persistence'])) {
                $options['conversation_persistence'] = (bool) $_POST['conversation_persistence'];
            }

            if (!$form_complete && isset($_POST['emoji_reactions'])) {
                $options['emoji_reactions'] = (bool) $_POST['emoji_reactions'];
            }

            if (!$form_complete && isset($_POST['show_online_status'])) {
                $options['show_online_status'] = (bool) $_POST['show_online_status'];
            }

            if (!$form_complete && isset($_POST['response_suggestions'])) {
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

            // v2.3.3 — enabled_strategies[]: the radio-style strategy picker
            // submits this as an array (single element, but the form uses
            // checkbox semantics so the field name has []). Without this
            // block the AJAX save dropped the strategy choice silently and
            // the page always reloaded showing the previously-saved value
            // (default 'ghost'). Whitelist against the 7 known strategies,
            // collapse to a single highest-priority slug, and reject
            // anything not unlocked by the active plan when the snapshot
            // is available.
            if ($form_complete) {
                $allowed_strategies = array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz');
                $incoming = isset($_POST['enabled_strategies']) && is_array($_POST['enabled_strategies'])
                    ? array_map('sanitize_text_field', wp_unslash($_POST['enabled_strategies']))
                    : array();
                $incoming = array_values(array_intersect($incoming, $allowed_strategies));
                if (empty($incoming)) {
                    $incoming = array('ghost'); // always-on fallback
                }

                // Collapse to a single strategy (UI is radio behaviour, but a
                // hand-crafted POST could send several — keep the highest one).
                if (count($incoming) > 1) {
                    $priority = array('blitz', 'closer', 'hunter', 'advisor', 'guide', 'host', 'ghost');
                    foreach ($priority as $slug) {
                        if (in_array($slug, $incoming, true)) { $incoming = array($slug); break; }
                    }
                }

                // Plan-cap: respect the cached plan snapshot's plan tier and
                // map it to the strategies that tier unlocks. The previous
                // implementation read $snapshot['enabledStrategies'] (the
                // merchant's currently-saved choice) and used it as the
                // "plan allowed" gate — so any strategy other than the one
                // already saved was silently reverted to 'ghost'. PlanState
                // does not include an 'allowedStrategies' field, so we mirror
                // the per-tier mapping locally (same table as in
                // templates/admin/configuration.php).
                $snapshot = get_transient('convertybot_plan_snapshot');
                if (is_array($snapshot) && isset($snapshot['plan']) && is_string($snapshot['plan'])) {
                    $plan_strategies_map = array(
                        'free_trial' => array('ghost'),
                        'starter'    => array('ghost', 'host'),
                        'growth'     => array('ghost', 'host', 'guide', 'advisor', 'closer'),
                        'pro'        => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
                        'business'   => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
                        'enterprise' => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
                    );
                    $plan_slug = $snapshot['plan'];
                    if (isset($plan_strategies_map[$plan_slug])) {
                        $plan_allowed = $plan_strategies_map[$plan_slug];
                        if (!in_array($incoming[0], $plan_allowed, true)) {
                            $incoming = array('ghost');
                        }
                    }
                }

                $options['enabled_strategies'] = $incoming;

                // Mirror the legacy integer for any backend that still reads it.
                $level_map = array('ghost' => 1, 'host' => 2, 'guide' => 3, 'advisor' => 4,
                                   'hunter' => 5, 'closer' => 6, 'blitz' => 7);
                $options['engagement_level'] = $level_map[$incoming[0]] ?? 4;
            }

            // engagement_tracking + show_cookie_consent (and the other 9
            // booleans) are now handled by the unified `$form_complete` block
            // above. When the marker is absent, fall back to single-field
            // updates so callers like the engagement-tracking-checkbox-only
            // partial-form path (`engagement_tracking_present`) still work.
            if (!$form_complete && isset($_POST['engagement_tracking_present'])) {
                $options['engagement_tracking'] = isset($_POST['engagement_tracking']) && $_POST['engagement_tracking'] === '1';
            }
            if (!$form_complete && !isset($options['engagement_tracking'])) {
                $options['engagement_tracking'] = true;
            }

            // v2.3.3 — Custom-branding image URLs. Only persisted when the
            // merchant's plan actually includes custom_branding (checked
            // against the live snapshot). Unsetting is done by saving an
            // empty string. esc_url_raw enforces a valid URL shape so a
            // paste typo can't corrupt the widget.
            $_snapshot_for_brand = get_transient('convertybot_plan_snapshot');
            $_has_custom_branding = is_array($_snapshot_for_brand)
                && !empty($_snapshot_for_brand['features']['custom_branding']);
            if ($_has_custom_branding) {
                if (isset($_POST['custom_avatar_url'])) {
                    $url = esc_url_raw(wp_unslash($_POST['custom_avatar_url']));
                    $options['custom_avatar_url'] = $url;
                }
                if (isset($_POST['custom_logo_url'])) {
                    $url = esc_url_raw(wp_unslash($_POST['custom_logo_url']));
                    $options['custom_logo_url'] = $url;
                }
            }

            // v2.3.3 — Developer tab fields. Validate the public token
            // shape (cbt_pk_ prefix + hex) so a copy-paste typo doesn't
            // become a permanent broken value. Allowed origins is a
            // comma-separated list of URLs — sanitize each.
            $public_token_changed = false;
            $clean_origins_arr = null;
            if (isset($_POST['public_api_token'])) {
                $token = sanitize_text_field(wp_unslash($_POST['public_api_token']));
                if ($token === '' || preg_match('/^cbt_pk_[a-f0-9]{16,}$/', $token)) {
                    $old = isset($options['public_api_token']) ? $options['public_api_token'] : '';
                    $options['public_api_token'] = $token;
                    $public_token_changed = ($old !== $token);
                }
                // Silently reject malformed tokens — keep the previous value.
            }
            if (isset($_POST['api_allowed_origins'])) {
                $raw = sanitize_text_field(wp_unslash($_POST['api_allowed_origins']));
                $parts = array_filter(array_map('trim', explode(',', $raw)));
                $clean = array();
                foreach ($parts as $p) {
                    $u = esc_url_raw($p);
                    if ($u) $clean[] = $u;
                }
                $options['api_allowed_origins'] = implode(', ', $clean);
                $clean_origins_arr = $clean;
            }

            // v2.3.3 — push token + CORS list to the backend so /api/public/*
            // can validate external requests against this shop. Best-effort:
            // a backend hiccup must not fail the WP save. Triggered whenever
            // either the token or the origins list is in the POST.
            if ($public_token_changed || $clean_origins_arr !== null) {
                $this->sync_public_api_token_to_backend(
                    $options['public_api_token'] ?? '',
                    $clean_origins_arr === null ? array() : $clean_origins_arr
                );
            }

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
        $current_period_end = '';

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
                $current_period_end = $shop_data['currentPeriodEnd'] ?? '';
            } else {
                // Fallback to cached data
                $subscription_status = $options['subscription_status'] ?? 'trial';
                $subscription_tier = $options['subscription_tier'] ?? 'free';
                $trial_ends_at = $options['trial_ends_at'] ?? '';
            }
        }

        // v2.3.1 — normalize British spelling so the grace-period logic
        // fires regardless of which enum variant the shop has at rest.
        if ($subscription_status === 'cancelled') {
            $subscription_status = 'canceled';
        }

        // v2.3.1 — detect "cancelled but grace period has already ended".
        // This is the state the merchant pays attention to: the chatbot
        // actually stops working. Before this, the notice claimed "you can
        // still use the chatbot until the end of your billing period" even
        // AFTER that date had passed — misleading.
        $grace_period_ended = false;
        if ($subscription_status === 'canceled' && !empty($current_period_end)) {
            try {
                $end_dt = new DateTime($current_period_end);
                if ($end_dt <= new DateTime()) {
                    $grace_period_ended = true;
                }
            } catch (Exception $e) { /* keep default false */ }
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
        // Show cancelled subscription notice — split into two variants:
        //   1. grace period active → informational blue banner
        //   2. grace period ended  → urgent red banner ("service paused")
        elseif ($subscription_status === 'canceled') {
            if ($grace_period_ended) {
                ?>
                <div class="notice notice-error is-dismissible convertybot-subscription-notice" style="border-left: 4px solid #d63638; padding: 15px; background: #fff; margin: 20px 20px 20px 0;">
                    <div style="display: flex; align-items: center; gap: 15px;">
                        <span class="dashicons dashicons-warning" style="font-size: 32px; color: #d63638;"></span>
                        <div style="flex: 1;">
                            <h3 style="margin: 0 0 8px 0; font-size: 16px; color: #d63638;">
                                <?php esc_html_e('Subscription Ended', 'convertybot'); ?>
                            </h3>
                            <p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">
                                <?php esc_html_e('Your billing period has ended. The chatbot and paid features (analytics export, integrations, proactive strategies) are paused until you reactivate the subscription.', 'convertybot'); ?>
                            </p>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary" style="background: #d63638; border-color: #d63638; text-decoration: none;">
                                <?php esc_html_e('Reactivate Now', 'convertybot'); ?>
                            </a>
                        </div>
                    </div>
                </div>
                <?php
            } else {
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
     * V2: AJAX proxy → GET /api/merchant/plan
     * Returns full plan shape: {plan, catalogue, packs}
     */
    public function ajax_get_plan() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $response = wp_remote_get($api_url . '/merchant/plan', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key,
            ),
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to fetch plan',
                'status' => $code,
            ));
            return;
        }

        // v2.3.0 — refresh the frontend widget's snapshot so visitors see the
        // latest subscription/quota state on the next pageview instead of
        // waiting for the 60s TTL. Cheap: just drops a transient.
        delete_transient('convertybot_plan_snapshot');

        // v2.3.3 — also clear the hard-override "widget denied" flag. If
        // the merchant just reactivated (this AJAX will have returned an
        // active plan state), the widget should unblock immediately rather
        // than wait for the 10-minute denied-TTL to expire. We could gate
        // on the returned `isActive` but dropping it unconditionally is
        // fine — a cancelled-plan load will simply re-set it on the next
        // /chat 403 round-trip.
        delete_transient('convertybot_widget_denied');

        // v2.3.2 — normalize the response for admin-subscription.js. The raw
        // backend shape has `catalogue` as an object keyed by PlanId, but the
        // JS expects an array with per-tier {slug, name, monthly, yearly,
        // features, proactiveStrategies, bullets}. Without this transform
        // `data.catalogue.length === undefined` → the JS silently falls back
        // to the static PHP `fallbackCatalogue` (which has no features) →
        // feature-comparison matrix renders all "—" cells.
        if (isset($data['catalogue']) && is_array($data['catalogue'])) {
            $data['catalogue'] = $this->normalize_catalogue_for_ui($data['catalogue']);
        }

        wp_send_json_success($data);
    }

    /**
     * v2.3.2 — Transform the raw PLAN_CONFIG object (keyed by PlanId) into
     * the array shape admin-subscription.js's grid + matrix renderers expect.
     *
     * Each tier gets:
     *   - slug, name, monthly, yearly, annualDiscountPct
     *   - features: { smart_coupons, analytics, ab_testing, custom_branding,
     *       export, api_access, multi_site, white_label,
     *       convertybot_branding_removal } with boolean values
     *   - proactiveStrategies: string[]
     *   - limits: { conversationsPerMonth, visitorsPerMonth }
     *
     * The backend's `customBranding` is tri-state (false / 'colors_avatar' /
     * 'full' / 'white_label'), and `smartCoupons` / `analytics` are similarly
     * tiered. For the feature-matrix we just want a yes/no column, so any
     * truthy string counts as enabled. Adjust here if the matrix ever grows
     * tier-level detail columns.
     */
    private function normalize_catalogue_for_ui($catalogue_obj) {
        $order = array('free_trial', 'starter', 'growth', 'pro', 'business', 'enterprise');
        $out = array();
        foreach ($order as $slug) {
            if (!isset($catalogue_obj[$slug]) || !is_array($catalogue_obj[$slug])) continue;
            $p = $catalogue_obj[$slug];

            $features = array(
                'smart_coupons'                => !empty($p['smartCoupons']),
                'analytics'                    => !empty($p['analytics']),
                'ab_testing'                   => !empty($p['abTesting']),
                'custom_branding'              => !empty($p['customBranding']),
                'export'                       => !empty($p['exportAllowed']),
                'api_access'                   => !empty($p['apiAccess']),
                'multi_site'                   => !empty($p['multiSite']),
                'white_label'                  => !empty($p['whiteLabel']),
                // "Remove Powered by" is ON when convertybotBranding is false.
                'convertybot_branding_removal' => empty($p['convertybotBranding']),
            );

            $out[] = array(
                'slug'                => $slug,
                'name'                => $p['displayName'] ?? ucfirst(str_replace('_', ' ', $slug)),
                'monthly'             => isset($p['priceMonthly']) ? $p['priceMonthly'] : null,
                'yearly'               => isset($p['priceAnnual']) ? $p['priceAnnual'] : null,
                'annualDiscountPct'    => isset($p['annualDiscountPct']) ? $p['annualDiscountPct'] : 0,
                'features'             => $features,
                'proactiveStrategies'  => isset($p['proactiveStrategies']) ? array_values($p['proactiveStrategies']) : array(),
                'integrations'         => isset($p['integrations']) ? array_values($p['integrations']) : array(),
                'limits'               => array(
                    'conversationsPerMonth' => array_key_exists('conversationsLimit', $p) ? $p['conversationsLimit'] : null,
                    'visitorsPerMonth'      => array_key_exists('visitorsLimit',     $p) ? $p['visitorsLimit']     : null,
                ),
                'supportLevel'         => $p['supportLevel'] ?? '',
                'custom'               => ($slug === 'enterprise'),
                'highlight'            => ($slug === 'growth'),
            );
        }
        return $out;
    }

    /**
     * V2: AJAX proxy → GET /api/merchant/usage
     */
    public function ajax_get_usage() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $response = wp_remote_get($api_url . '/merchant/usage', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key,
            ),
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to fetch usage',
                'status' => $code,
            ));
            return;
        }

        wp_send_json_success($data);
    }

    /**
     * V2: AJAX proxy → POST /api/merchant/checkout
     * Accepts either {plan, interval} for plans OR {pack} for packs.
     * Backend returns {url} for Stripe Checkout.
     */
    public function ajax_merchant_checkout() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $plan = isset($_POST['plan']) ? sanitize_text_field(wp_unslash($_POST['plan'])) : '';
        $interval = isset($_POST['interval']) ? sanitize_text_field(wp_unslash($_POST['interval'])) : 'monthly';
        $pack = isset($_POST['pack']) ? sanitize_text_field(wp_unslash($_POST['pack'])) : '';

        if (empty($plan) && empty($pack)) {
            wp_send_json_error(array('error' => 'Either plan or pack is required'));
            return;
        }

        // Build redirect URLs pointing back to the subscription admin page
        $return_base = admin_url('admin.php?page=convertybot-subscription');
        $success_url = isset($_POST['successUrl'])
            ? esc_url_raw(wp_unslash($_POST['successUrl']))
            : add_query_arg('success', 'true', $return_base);
        $cancel_url = isset($_POST['cancelUrl'])
            ? esc_url_raw(wp_unslash($_POST['cancelUrl']))
            : add_query_arg('cancelled', 'true', $return_base);

        $body = array(
            'successUrl' => $success_url,
            'cancelUrl' => $cancel_url,
        );

        if (!empty($pack)) {
            $body['pack'] = $pack;
        } else {
            $body['plan'] = $plan;
            $body['interval'] = in_array($interval, array('monthly', 'yearly', 'annual'), true) ? $interval : 'monthly';
        }

        $response = wp_remote_post($api_url . '/merchant/checkout', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key,
            ),
            'body' => wp_json_encode($body),
            'timeout' => 30,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || empty($data['url'])) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to create checkout',
                'status' => $code,
            ));
            return;
        }

        wp_send_json_success(array('url' => $data['url']));
    }

    /**
     * V2: AJAX proxy → POST /api/merchant/portal
     */
    public function ajax_merchant_portal() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $return_url = isset($_POST['returnUrl'])
            ? esc_url_raw(wp_unslash($_POST['returnUrl']))
            : admin_url('admin.php?page=convertybot-subscription');

        $response = wp_remote_post($api_url . '/merchant/portal', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key,
            ),
            'body' => wp_json_encode(array('returnUrl' => $return_url)),
            'timeout' => 30,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }

        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);

        if ($code !== 200 || empty($data['url'])) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to open portal',
                'status' => $code,
            ));
            return;
        }

        wp_send_json_success(array('url' => $data['url']));
    }

    /**
     * AJAX — slim plan-features fetch for configuration.php client-side gating.
     *
     * Returns `{ ok: true, plan: string, features: { smart_coupons, analytics,
     * ab_testing, custom_branding, export, api_access, multi_site, white_label,
     * convertybot_branding_removal } }`. The configuration page falls back to
     * the server-seeded `convertybot_options.subscription_tier` if this AJAX
     * call fails — this is the live-source-of-truth path.
     */
    public function ajax_get_plan_features() {
        check_ajax_referer('convertybot_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $response = wp_remote_get($api_url . '/merchant/plan', array(
            'headers' => array('X-API-Key' => $api_key),
            'timeout' => 10,
            'sslverify' => false,
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            wp_send_json_error(array('error' => 'plan_fetch_failed'));
            return;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if (empty($data['plan'])) {
            wp_send_json_error(array('error' => 'malformed_plan_payload'));
            return;
        }
        // v2.3.1 — also refresh the cached snapshot so other surfaces
        // (export gate, widget-hide) see the freshly fetched state without
        // waiting for their own 5-min TTL.
        if (is_array($data['plan'])) {
            set_transient('convertybot_plan_snapshot', $data['plan'], 5 * MINUTE_IN_SECONDS);
        }

        // Derive allowed strategies from the plan catalogue the backend
        // returns under `catalogue` — this matches PLAN_CONFIG exactly, so
        // the config page never disagrees with what the server will enforce.
        // The backend field name is `proactiveStrategies` (see PlanDefinition
        // in api/src/config/plans.ts).
        $plan_slug = $data['plan']['plan'] ?? 'free_trial';
        $allowed_strategies = array();
        if (isset($data['catalogue'][$plan_slug]['proactiveStrategies']) && is_array($data['catalogue'][$plan_slug]['proactiveStrategies'])) {
            $allowed_strategies = $data['catalogue'][$plan_slug]['proactiveStrategies'];
        }

        // v2.3.2 — PlanState.features is `Record<FeatureName, boolean>` (an
        // OBJECT). admin-configuration.js's applyPlanFeatures expects an
        // ARRAY of enabled-feature names (calls `features.indexOf(requires)`)
        // and bails early if the payload isn't an array. That silent bail
        // was why strategy cards stayed locked on Business, plan-gated
        // fields stayed disabled, etc. Convert here so every consumer sees
        // the shape its author expected.
        $features_obj = is_array($data['plan']['features'] ?? null) ? $data['plan']['features'] : array();
        $features_arr = array();
        foreach ($features_obj as $name => $enabled) {
            if ($enabled) $features_arr[] = $name;
        }

        wp_send_json_success(array(
            'plan'              => $plan_slug,
            'planDisplayName'   => $data['plan']['planDisplayName'] ?? '',
            'status'            => $data['plan']['status'] ?? '',
            'isActive'          => isset($data['plan']['isActive']) ? (bool) $data['plan']['isActive'] : true,
            'features'          => $features_arr,
            'allowedStrategies' => $allowed_strategies,
            'enabledStrategies' => $data['plan']['enabledStrategies'] ?? array(),
        ));
    }

    /**
     * AJAX — persist the merchant's enabled-strategies allowlist.
     * Plan-cap is enforced server-side by /api/merchant/strategies.
     */
    public function ajax_save_strategies() {
        check_ajax_referer('convertybot_admin_nonce', 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }

        $strategies = isset($_POST['strategies']) && is_array($_POST['strategies'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['strategies']))
            : array();

        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');

        $response = wp_remote_post($api_url . '/merchant/strategies', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key'    => $api_key,
            ),
            'body'    => wp_json_encode(array('strategies' => $strategies)),
            'timeout' => 15,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200 || empty($data['ok'])) {
            wp_send_json_error(array(
                'error'  => isset($data['error']) ? $data['error'] : 'save_failed',
                'status' => $code,
            ));
            return;
        }
        wp_send_json_success(array(
            'strategies'              => $data['strategies'] ?? array(),
            'rejectedUpgradeRequired' => $data['rejectedUpgradeRequired'] ?? array(),
        ));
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

    // -----------------------------------------------------------------
    // Integrations (Klaviyo / Mailchimp / etc.) — added in 2.2.0
    // -----------------------------------------------------------------

    /**
     * Shared helper — returns [api_url, api_key] or sends a JSON error and
     * returns null. Every integration AJAX handler funnels through this.
     */
    private function integrations_get_api_context() {
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return null;
        }
        $plugin = convertybot();
        $api_url = $plugin->get_api_url();
        $options = get_option('convertybot_options');
        $api_key = $plugin->decrypt_api_key($options['api_key'] ?? '');
        if (empty($api_key)) {
            wp_send_json_error(array('error' => 'Plugin not connected to backend (missing API key).'));
            return null;
        }
        return array('url' => $api_url, 'key' => $api_key);
    }

    /**
     * GET /api/merchant/integrations — list all providers + their connect status.
     */
    public function ajax_integrations_list() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $response = wp_remote_get($ctx['url'] . '/merchant/integrations', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $ctx['key'],
            ),
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to fetch integrations',
                'status' => $code,
            ));
            return;
        }
        wp_send_json_success($data);
    }

    /**
     * POST /api/merchant/integrations/:provider/connect.
     *
     * v2.3.3 — accepts two credential shapes depending on provider kind:
     *   - API-key providers (klaviyo, mailchimp):  POSTed body carries `apiKey`
     *   - Webhook-flavoured providers (custom_webhook, zapier, n8n, make,
     *     slack, webhook): POSTed body carries `url` + optional `secret`
     *
     * Previously the handler unconditionally required `apiKey` and rejected
     * webhook connects with "Missing provider or apiKey" — the exact error
     * the merchant saw when pasting a custom webhook URL.
     */
    public function ajax_integration_connect() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $provider = isset($_POST['provider']) ? sanitize_text_field(wp_unslash($_POST['provider'])) : '';
        if (empty($provider)) {
            wp_send_json_error(array('error' => 'Missing provider'));
            return;
        }

        $allowed = array('klaviyo', 'mailchimp', 'zapier', 'slack', 'webhook',
                         'custom_webhook', 'n8n', 'make', 'meta_ads', 'google_analytics');
        if (!in_array($provider, $allowed, true)) {
            wp_send_json_error(array('error' => 'Unknown provider'));
            return;
        }

        // Build the credentials payload per provider kind.
        $webhook_flavors = array('custom_webhook', 'zapier', 'n8n', 'make', 'slack', 'webhook');
        $credentials = array();

        if (in_array($provider, $webhook_flavors, true)) {
            $url = isset($_POST['url']) ? esc_url_raw(wp_unslash($_POST['url'])) : '';
            if (empty($url)) {
                wp_send_json_error(array(
                    'error' => 'missing_url',
                    'message' => __('Endpoint URL is required for webhook providers.', 'convertybot'),
                ));
                return;
            }
            $credentials['url'] = $url;
            if (!empty($_POST['secret'])) {
                $credentials['secret'] = sanitize_text_field(wp_unslash($_POST['secret']));
            }
        } else {
            // API-key providers (klaviyo, mailchimp, meta_ads, google_analytics).
            $api_key = isset($_POST['apiKey']) ? sanitize_text_field(wp_unslash($_POST['apiKey'])) : '';
            if (empty($api_key)) {
                wp_send_json_error(array(
                    'error' => 'missing_api_key',
                    'message' => __('API key is required for this provider.', 'convertybot'),
                ));
                return;
            }
            $credentials['apiKey'] = $api_key;
        }

        $response = wp_remote_post($ctx['url'] . '/merchant/integrations/' . $provider . '/connect', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $ctx['key'],
            ),
            'body' => wp_json_encode(array('credentials' => $credentials)),
            'timeout' => 25,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Connection failed',
                'status' => $code,
                'data' => $data,
            ));
            return;
        }
        wp_send_json_success($data);
    }

    /**
     * POST /api/merchant/integrations/:provider/disconnect.
     */
    public function ajax_integration_disconnect() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $provider = isset($_POST['provider']) ? sanitize_text_field(wp_unslash($_POST['provider'])) : '';
        if (empty($provider)) {
            wp_send_json_error(array('error' => 'Missing provider'));
            return;
        }

        $response = wp_remote_post($ctx['url'] . '/merchant/integrations/' . $provider . '/disconnect', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $ctx['key'],
            ),
            'body' => '{}',
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        wp_send_json_success($data ?: array('ok' => true, 'provider' => $provider));
    }

    /**
     * GET /api/merchant/integrations/mailchimp/audiences — list-picker source.
     */
    public function ajax_integration_audiences() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $response = wp_remote_get($ctx['url'] . '/merchant/integrations/mailchimp/audiences', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $ctx['key'],
            ),
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code !== 200) {
            wp_send_json_error(array(
                'error' => isset($data['error']) ? $data['error'] : 'Failed to load audiences',
                'status' => $code,
            ));
            return;
        }
        wp_send_json_success($data);
    }

    /**
     * POST /api/merchant/integrations/mailchimp/configure — persist chosen list.
     */
    public function ajax_integration_configure() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $provider = isset($_POST['provider']) ? sanitize_text_field(wp_unslash($_POST['provider'])) : 'mailchimp';
        $listId   = isset($_POST['listId'])   ? sanitize_text_field(wp_unslash($_POST['listId']))   : '';
        if (empty($listId)) {
            wp_send_json_error(array('error' => 'Missing listId'));
            return;
        }

        $response = wp_remote_post($ctx['url'] . '/merchant/integrations/' . $provider . '/configure', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $ctx['key'],
            ),
            'body' => wp_json_encode(array('listId' => $listId)),
            'timeout' => 20,
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        wp_send_json_success($data ?: array('ok' => true));
    }

    /**
     * AJAX — recent dispatch history for the activity-log table.
     * GET-style: supports `provider` filter + `limit` (default 25, max 100).
     */
    public function ajax_integration_activity() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $provider = isset($_POST['provider']) ? sanitize_text_field(wp_unslash($_POST['provider'])) : '';
        $limit    = isset($_POST['limit']) ? min(100, max(1, intval($_POST['limit']))) : 25;
        $qs = http_build_query(array_filter(array(
            'provider' => $provider ?: null,
            'limit'    => $limit,
        )));

        $response = wp_remote_get($ctx['url'] . '/merchant/integrations/activity?' . $qs, array(
            'headers' => array('X-API-Key' => $ctx['key']),
            'timeout' => 15,
            'sslverify' => false,
        ));
        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $data = json_decode(wp_remote_retrieve_body($response), true);
        wp_send_json_success($data ?: array('entries' => array()));
    }

    /**
     * AJAX — sample event payloads catalogue. Cached client-side; used by the
     * "What gets sent?" preview drawer in the integrations admin page.
     */
    public function ajax_integration_samples() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $response = wp_remote_get($ctx['url'] . '/merchant/integrations/sample-payloads', array(
            'headers' => array('X-API-Key' => $ctx['key']),
            'timeout' => 10,
            'sslverify' => false,
        ));
        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        // v2.3.1 — the API returns `{ ok, events, payloads }` where `payloads`
        // is keyed by event name with { description, sentTo, payload }. The
        // admin JS expects that object under `samples` — unwrap here so the
        // "What gets sent?" drawer actually populates. Previously we forwarded
        // the full envelope and the JS's `Object.keys` saw `ok|events|payloads`
        // (no .payload field on any) → silent "No samples available".
        $data = json_decode(wp_remote_retrieve_body($response), true);
        $samples = (is_array($data) && isset($data['payloads']) && is_array($data['payloads']))
            ? $data['payloads']
            : array();
        wp_send_json_success(array('samples' => $samples));
    }

    /**
     * AJAX — fire a synthetic test event to a connected provider so the
     * merchant gets immediate feedback. Returns full DispatchResult with
     * statusCode + durationMs + responseSnippet.
     */
    public function ajax_integration_test() {
        check_ajax_referer('convertybot_subscription_nonce', 'nonce');
        $ctx = $this->integrations_get_api_context();
        if (!$ctx) return;

        $provider = isset($_POST['provider']) ? sanitize_text_field(wp_unslash($_POST['provider'])) : '';
        $event    = isset($_POST['event'])    ? sanitize_text_field(wp_unslash($_POST['event']))    : 'chat.session_ended';
        if (empty($provider)) {
            wp_send_json_error(array('error' => 'Missing provider'));
            return;
        }

        $response = wp_remote_post(
            $ctx['url'] . '/merchant/integrations/' . rawurlencode($provider) . '/test?event=' . rawurlencode($event),
            array(
                'headers' => array('X-API-Key' => $ctx['key']),
                'body'    => '',
                'timeout' => 20,
                'sslverify' => false,
            )
        );
        if (is_wp_error($response)) {
            wp_send_json_error(array('error' => $response->get_error_message()));
            return;
        }
        $code = wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($code >= 400) {
            wp_send_json_error(array(
                'error'  => isset($data['error']) ? $data['error'] : 'test_failed',
                'detail' => $data,
                'status' => $code,
            ));
            return;
        }
        wp_send_json_success($data ?: array('ok' => true));
    }
}