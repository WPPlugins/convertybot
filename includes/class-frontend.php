<?php
/**
 * Frontend functionality
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Frontend {
    
    private static $instance = null;
    private $options;
    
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
        $this->options = get_option('convertybot_options', array());
        $this->init_hooks();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        // AJAX handlers (must be registered for both admin and frontend)
        add_action('wp_ajax_convertybot_chat', array($this, 'handle_chat'));
        add_action('wp_ajax_nopriv_convertybot_chat', array($this, 'handle_chat'));

        add_action('wp_ajax_convertybot_start_session', array($this, 'handle_start_session'));
        add_action('wp_ajax_nopriv_convertybot_start_session', array($this, 'handle_start_session'));

        // v2.4.0 — server-side fallback when the widget's localStorage was
        // wiped but the convertybot_session_id cookie survives.
        add_action('wp_ajax_convertybot_get_session_history', array($this, 'handle_get_session_history'));
        add_action('wp_ajax_nopriv_convertybot_get_session_history', array($this, 'handle_get_session_history'));

        add_action('wp_ajax_convertybot_get_products', array($this, 'handle_get_products'));
        add_action('wp_ajax_nopriv_convertybot_get_products', array($this, 'handle_get_products'));

        // v2.4.5 — "Add to cart" icon on the chat product cards.
        add_action('wp_ajax_convertybot_add_to_cart', array($this, 'handle_add_to_cart'));
        add_action('wp_ajax_nopriv_convertybot_add_to_cart', array($this, 'handle_add_to_cart'));
        add_action('wp_ajax_convertybot_cart_status', array($this, 'handle_cart_status'));
        add_action('wp_ajax_nopriv_convertybot_cart_status', array($this, 'handle_cart_status'));

        add_action('wp_ajax_convertybot_track_event', array($this, 'handle_track_event'));
        add_action('wp_ajax_nopriv_convertybot_track_event', array($this, 'handle_track_event'));
        
        // Frontend-only hooks
        if (!is_admin()) {
            add_action('wp_enqueue_scripts', array($this, 'enqueue_scripts'));
            add_action('wp_footer', array($this, 'render_chatbot'));
        }
    }
    
    /**
     * Enqueue frontend scripts and styles
     */
    public function enqueue_scripts() {
        // Check if chatbot is enabled
        if (empty($this->options['chatbot_enabled'])) {
            return;
        }

        // Check if should show on current page
        if (!$this->should_show_on_page()) {
            return;
        }

        // v2.3.0 — do not enqueue widget assets when the shop cannot serve chat
        // (inactive subscription or quota exhausted). Matches render_chatbot().
        if (!$this->is_widget_available()) {
            return;
        }
        
        // Enqueue styles - use frontend.css with product cards styling
        wp_enqueue_style(
            'convertybot-frontend',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/frontend.css',
            array(),
            CONVERTYBOT_VERSION
        );

        // Enqueue additional product cards inline CSS
        wp_enqueue_style(
            'convertybot-product-cards',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/product-cards-inline.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Enqueue products modal CSS
        wp_enqueue_style(
            'convertybot-products-modal',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/products-modal.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Enqueue improved products modal CSS
        wp_enqueue_style(
            'convertybot-products-modal-improved',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/products-modal-improved.css',
            array('convertybot-products-modal'),
            CONVERTYBOT_VERSION
        );

        // Enqueue chat modal fixes CSS
        wp_enqueue_style(
            'convertybot-chat-modal-fixes',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/chat-modal-fixes.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Enqueue chatbot improvements CSS (modern fixes and enhancements)
        wp_enqueue_style(
            'convertybot-improvements',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/chatbot-improvements.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Enqueue widget accessibility CSS
        wp_enqueue_style(
            'convertybot-frontend-widget-a11y',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/frontend-widget-a11y.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Enqueue proactive engagement CSS
        wp_enqueue_style(
            'convertybot-proactive-engagement',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/proactive-engagement.css',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION
        );

        // Add inline CSS for dynamic theme colors (CSS custom properties)
        $primary_color = esc_attr($this->options['secondary_color'] ?? '#040404');
        $accent_color = esc_attr($this->options['accent_color'] ?? '#2a2a2a');
        $bg_color = esc_attr($this->options['background_color'] ?? '#ffffff');
        $inline_css = ":root {
            --convertybot-primary: {$primary_color};
            --convertybot-accent: {$accent_color};
            --convertybot-bg: {$bg_color};
            --convertybot-gradient: linear-gradient(135deg, var(--convertybot-primary) 0%, var(--convertybot-accent) 100%);
        }";
        wp_add_inline_style('convertybot-frontend', $inline_css);

        // Enqueue scripts
        wp_enqueue_script(
            'convertybot-frontend',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/frontend.js',
            array('jquery'),
            CONVERTYBOT_VERSION,
            true
        );

        // Enqueue product cards handler
        wp_enqueue_script(
            'convertybot-product-cards',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/product-cards-handler.js',
            array('convertybot-frontend'),
            CONVERTYBOT_VERSION,
            true
        );

        // Enqueue proactive engagement engine
        wp_enqueue_script(
            'convertybot-proactive-engagement',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/proactive-engagement.js',
            array('jquery', 'convertybot-frontend'),
            CONVERTYBOT_VERSION,
            true
        );

        // Enqueue migration handler (guest-to-user migration on account creation)
        wp_enqueue_script(
            'convertybot-migration-handler',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/migration-handler.js',
            array('jquery'),
            CONVERTYBOT_VERSION,
            true
        );

        // ✅ FIX Bug 2: Get logged-in user info for customer detection
        $user_info = $this->get_current_user_info();

        // ✅ FIX: Get decrypted API key for JavaScript migration
        $plugin_instance = convertybot();
        $api_key = '';
        if ($plugin_instance) {
            $options = get_option('convertybot_options', array());
            if (!empty($options['api_key']) && method_exists($plugin_instance, 'decrypt_api_key')) {
                $api_key = $plugin_instance->decrypt_api_key($options['api_key']);
            }
        }

        // Localize script with configuration
        wp_localize_script('convertybot-frontend', 'convertyBotConfig', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'apiUrl' => convertybot()->get_api_url(),
            'apiKey' => $api_key, // ✅ FIX: Add decrypted API key for JS migration
            'nonce' => wp_create_nonce('convertybot_frontend_nonce'),
            'chatbotEnabled' => true,
            'autoOpen' => !empty($this->options['auto_open']),
            'chatbotName' => $this->options['chatbot_name'] ?? 'AI Assistant',
            'welcomeMessage' => $this->options['welcome_message'] ?? __('Hello! How can I help you today?', 'convertybot'),
            'buttonText' => $this->options['button_text'] ?? __('Chat with us', 'convertybot'),
            'headerText' => $this->options['header_text'] ?? __('AI Shopping Assistant', 'convertybot'),
            'soundEnabled' => !empty($this->options['sound_enabled']),
            'soundVolume' => $this->options['sound_volume'] ?? 0.5,
            'showTimestamps' => !empty($this->options['show_timestamps']),
            'showTypingIndicator' => !empty($this->options['show_typing_indicator']),
            'emojiReactions' => !empty($this->options['emoji_reactions']),
            'showOnlineStatus' => !empty($this->options['show_online_status']),
            'responseSuggestions' => !empty($this->options['response_suggestions']),
            'themeMode' => $this->options['theme_mode'] ?? 'auto',
            'backgroundColor' => $this->options['background_color'] ?? '#ffffff',
            'secondaryColor' => $this->options['secondary_color'] ?? '#007cba',
            'shopUrl' => get_site_url(),
            'shopName' => get_bloginfo('name'),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'viewProductText' => __('View product', 'convertybot'),
            // v2.4.5 — chat card texts and prices in the shop's language.
            'locale' => str_replace('_', '-', determine_locale()),
            'i18n' => array(
                'priceOnRequest' => __('Price on request', 'convertybot'),
                'viewProduct'   => __('View product', 'convertybot'),
                'addToCart'     => __('Add to cart', 'convertybot'),
                'added'         => __('Added to your cart', 'convertybot'),
                'viewCart'      => __('View cart', 'convertybot'),
                'chooseOptions' => __('Choose options →', 'convertybot'),
                'outOfStock'    => __('Out of stock', 'convertybot'),
                'tryAgain'      => __('Try again', 'convertybot'),
                /* translators: %d: number of reviews */
                'reviews'       => __('%d reviews', 'convertybot'),
                'noReviews'     => __('No reviews yet', 'convertybot'),
                /* translators: %d: number of other products */
                'moreProducts'  => __('See %d more products', 'convertybot'),
                /* translators: %d: number of hidden products */
                'showMore'      => __('Show more (%d products)', 'convertybot'),
                'oneReview'      => __('1 review', 'convertybot'),
                'oneMoreProduct' => __('See 1 more product', 'convertybot'),
                'showOneMore'    => __('Show 1 more product', 'convertybot'),
            ),
            'currencySymbol' => function_exists('get_woocommerce_currency_symbol') ? get_woocommerce_currency_symbol() : '$',
            // ✅ FIX Bug 2: Add user info for logged-in customer detection
            'isLoggedIn' => $user_info['isLoggedIn'],
            'userId' => $user_info['userId'],
            'userEmail' => $user_info['userEmail'],
            'userName' => $user_info['userName'],
            // ✅ FIX Bug 6: Debug mode for console logs (default: false in production)
            'debug' => defined('WP_DEBUG') && WP_DEBUG && defined('SCRIPT_DEBUG') && SCRIPT_DEBUG,
            'useWebAudioForSounds' => true,
            // Proactive engagement config
            'engagementLevel' => intval($this->options['engagement_level'] ?? 4),
            'pageType' => $this->get_current_page_type(),
            'productName' => $this->get_current_product_name(),
            'productId' => $this->get_current_product_id(),
            'categorySlug' => $this->get_current_category_slug(),
            // Proactive coupon rules (lightweight, no codes exposed)
            'couponRules' => $this->get_proactive_coupon_rules(),
            // v2.3.2 — "Powered by ConvertyBot" badge is plan-gated via the
            // `convertybot_branding_removal` feature flag. Pro+/Business/
            // Enterprise remove it; lower tiers keep it. We derive the flag
            // from the cached `/merchant/plan` snapshot (same one used by
            // is_widget_available), with the stored WP option as a fallback
            // for the first pageload before the snapshot is populated.
            // Previously this read a static WP option that was never synced
            // with Stripe plan changes, so a Business shop still showed the
            // badge forever.
            'convertybot_branding' => $this->should_show_convertybot_branding(),
            'supportEmail' => $this->options['shop_email'] ?? get_option('admin_email'),
            // v2.3.3 — custom-branding image URLs. Only emitted when the
            // plan allows it AND at least one URL is set; widget reads
            // these and swaps the default avatar/logo accordingly.
            'customAvatarUrl' => $this->get_custom_branding_url('avatar'),
            'customLogoUrl'   => $this->get_custom_branding_url('logo'),
        ));
    }

    /**
     * v2.3.3 — public wrapper for templates. Keeps the actual logic private
     * but lets `templates/frontend/chatbot-widget.php` call it via the
     * class instance without exposing the whole class surface.
     */
    public function get_custom_branding_url_public($which) {
        return $this->get_custom_branding_url($which);
    }

    /**
     * v2.3.3 — return the stored custom avatar / logo URL ONLY when:
     *   1. The plan includes the `custom_branding` feature, AND
     *   2. The subscription is still active (not canceled past grace,
     *      not expired). Once a shop's sub goes inactive the widget
     *      reverts to the default Gabriel avatar + chatbot name —
     *      stripping a paid-tier perk the merchant is no longer entitled
     *      to. Same rationale as `should_show_convertybot_branding`.
     *
     * Returns empty string when either condition fails. The widget
     * template + addMessage() in frontend.js fall back to defaults when
     * the URL is empty.
     */
    private function get_custom_branding_url($which) {
        $snapshot = $this->get_plan_snapshot();
        if (!is_array($snapshot)) return '';

        $has_custom = !empty($snapshot['features']['custom_branding']);
        if (!$has_custom) return '';

        // Subscription must be active. Status check covers canceled (v2),
        // cancelled (v1), expired. isActive flag is the explicit signal.
        $status = isset($snapshot['status']) ? strtolower((string) $snapshot['status']) : '';
        $is_active = isset($snapshot['isActive']) ? (bool) $snapshot['isActive'] : true;
        $inactive_statuses = array('canceled', 'cancelled', 'expired');
        if (!$is_active || in_array($status, $inactive_statuses, true)) {
            return '';
        }

        $key = $which === 'logo' ? 'custom_logo_url' : 'custom_avatar_url';
        return isset($this->options[$key]) ? (string) $this->options[$key] : '';
    }

    /**
     * v2.3.2 — authoritative check for whether the "Powered by ConvertyBot"
     * footer should be rendered. Reads the cached plan snapshot; if the
     * snapshot says branding removal is enabled, hide the badge.
     * Fail-safe: if the snapshot is missing (first pageload after install,
     * network error) we show the badge — it's the safer default than
     * accidentally hiding it for a Free tier.
     */
    private function should_show_convertybot_branding() {
        $snapshot = $this->get_plan_snapshot();

        if (is_array($snapshot) && isset($snapshot['features']) && is_array($snapshot['features'])) {
            $removal = !empty($snapshot['features']['convertybot_branding_removal']);
            return !$removal;
        }

        // No snapshot → fall back to the WP option (default true = show badge).
        return !isset($this->options['convertybot_branding'])
            ? true
            : (bool) $this->options['convertybot_branding'];
    }
    
    /**
     * Check if chatbot should show on current page
     */
    private function should_show_on_page() {
        $show_on_pages = $this->options['show_on_pages'] ?? array('shop', 'product', 'cart');
        
        // Always show on shop page
        if (is_shop() && in_array('shop', $show_on_pages)) {
            return true;
        }
        
        // Show on product pages
        if (is_product() && in_array('product', $show_on_pages)) {
            return true;
        }
        
        // Show on cart page
        if (is_cart() && in_array('cart', $show_on_pages)) {
            return true;
        }
        
        // Show on checkout page
        if (is_checkout() && in_array('checkout', $show_on_pages)) {
            return true;
        }
        
        // Show on home page
        if (is_front_page() && in_array('home', $show_on_pages)) {
            return true;
        }
        
        // Show on all pages if configured
        if (in_array('all', $show_on_pages)) {
            return true;
        }
        
        return false;
    }

    /**
     * ✅ FIX Bug 2: Get current user info for logged-in customer detection
     */
    private function get_current_user_info() {
        $user_info = array(
            'isLoggedIn' => false,
            'userId' => null,
            'userEmail' => null,
            'userName' => null
        );

        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            $user_info['isLoggedIn'] = true;
            $user_info['userId'] = $current_user->ID;
            $user_info['userEmail'] = $current_user->user_email;
            $user_info['userName'] = $current_user->display_name ?: $current_user->user_login;
        }

        return $user_info;
    }

    /**
     * Get the current page type for proactive engagement context
     */
    private function get_current_page_type() {
        if (function_exists('is_product') && is_product()) return 'product';
        if (function_exists('is_shop') && is_shop()) return 'shop';
        if (function_exists('is_cart') && is_cart()) return 'cart';
        if (function_exists('is_checkout') && is_checkout()) return 'checkout';
        if (is_front_page()) return 'home';
        if (function_exists('is_product_category') && is_product_category()) return 'category';
        return 'other';
    }

    /**
     * Get the current product name (if on a product page)
     */
    private function get_current_product_name() {
        if (function_exists('is_product') && is_product()) {
            global $product;
            if ($product && is_a($product, 'WC_Product')) {
                return $product->get_name();
            }
            // Fallback to post title
            return get_the_title();
        }
        return '';
    }

    /**
     * Get the current product ID (if on a product page)
     */
    private function get_current_product_id() {
        if (function_exists('is_product') && is_product()) {
            global $product;
            if ($product && is_a($product, 'WC_Product')) {
                return (string) $product->get_id();
            }
            return (string) get_the_ID();
        }
        return '';
    }

    /**
     * Get the current category slug (if on a category page)
     */
    private function get_current_category_slug() {
        if (function_exists('is_product_category') && is_product_category()) {
            $term = get_queried_object();
            if ($term && isset($term->slug)) {
                return $term->slug;
            }
        }
        return '';
    }

    /**
     * Get active coupon rules formatted for proactive engagement.
     * Maps DB rules to a lightweight format the JS behavior watcher can evaluate.
     */
    private function get_proactive_coupon_rules() {
        if (!class_exists('ConvertyBot_Coupon_Manager')) {
            return array();
        }
        $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();
        if (!$coupon_manager || !method_exists($coupon_manager, 'get_coupon_rules')) {
            return array();
        }

        $rules = $coupon_manager->get_coupon_rules(true); // active only
        if (empty($rules) || !is_array($rules)) {
            return array();
        }

        $frontend_rules = array();
        foreach ($rules as $rule) {
            $count_before = count($frontend_rules);

            // Map each DB rule to one or more proactive conditions
            $base = array(
                'active'         => true,
                'couponCode'     => '', // Don't expose the actual code — AI will tease it
                'discountType'   => $rule->discount_type ?? 'percentage',
                'discountValue'  => floatval($rule->discount_value ?? 10),
                'targetProduct'  => '',
                'targetCategory' => '',
            );

            // Set target based on rule type
            $target_ids = !empty($rule->target_ids) ? explode(',', $rule->target_ids) : array();

            if ($rule->rule_type === 'product' && !empty($target_ids)) {
                if (function_exists('wc_get_product')) {
                    $product = wc_get_product(intval($target_ids[0]));
                    if ($product) {
                        $base['targetProduct'] = $product->get_name();
                        $frontend_rules[] = array_merge($base, array(
                            'condition' => 'product_visit',
                            'productId' => (string) $target_ids[0],
                        ));
                    }
                }
            }

            if ($rule->rule_type === 'category' && !empty($target_ids)) {
                $term = get_term(intval($target_ids[0]), 'product_cat');
                if ($term && !is_wp_error($term)) {
                    $base['targetCategory'] = $term->name;
                    $frontend_rules[] = array_merge($base, array(
                        'condition' => 'category_visit',
                        'category'  => $term->slug,
                    ));
                }
            }

            // Behavior-based conditions from the rule's engagement thresholds
            if (!empty($rule->min_time_spent) && intval($rule->min_time_spent) > 0) {
                $frontend_rules[] = array_merge($base, array(
                    'condition' => 'time_on_site',
                    'threshold' => intval($rule->min_time_spent),
                ));
            }

            if (!empty($rule->min_clicks) && intval($rule->min_clicks) > 0) {
                $frontend_rules[] = array_merge($base, array(
                    'condition' => 'products_viewed',
                    'threshold' => intval($rule->min_clicks),
                ));
            }

            // Cart-based rules (cart_total type) → trigger when visiting cart
            if ($rule->rule_type === 'cart_total') {
                $frontend_rules[] = array_merge($base, array(
                    'condition' => 'cart_visit',
                ));
            }

            // If no specific conditions were added for this rule, use page_views as a general trigger
            if (count($frontend_rules) === $count_before) {
                $frontend_rules[] = array_merge($base, array(
                    'condition' => 'page_views',
                    'threshold' => 3,
                ));
            }
        }

        // Limit to 5 rules max to keep the payload small
        return array_slice($frontend_rules, 0, 5);
    }

    /**
     * Render chatbot widget
     */
    public function render_chatbot() {
        // Check if chatbot is enabled
        if (empty($this->options['chatbot_enabled'])) {
            return;
        }

        // Check if should show on current page
        if (!$this->should_show_on_page()) {
            return;
        }

        // v2.3.0 — hide widget entirely when chat cannot function. Showing a
        // broken widget that errors on every message is worse UX than showing
        // nothing: customers never see "Service unavailable" toasts from a
        // cancelled/expired shop or one that has burned through its quota.
        if (!$this->is_widget_available()) {
            return;
        }

        // v2.3.2 — expose branding flag to the included template so the
        // "Powered by" footer is omitted at render time for Pro+/Business/
        // Enterprise plans. Avoids a flash of the badge before JS could hide
        // it. The template reads `$cb_show_branding`.
        $cb_show_branding = $this->should_show_convertybot_branding();

        // Include template
        include CONVERTYBOT_PLUGIN_PATH . 'templates/frontend/chatbot-widget.php';
    }

    /**
     * v2.3.0 — Decide whether the widget can actually serve a conversation
     * right now. Fail-open on network/API errors so a temporary backend
     * outage does not make the widget vanish for real shops.
     *
     * Cached in a 60-second transient to avoid hitting /merchant/plan on every
     * pageview. Invalidated on 403/429 from /chat (see handle_chat) and via
     * cb_invalidate_plan_snapshot() after admin plan changes.
     */
    private function is_widget_available() {
        // v2.3.3 — hard-override signal. When `/chat` has recently returned
        // 403 subscription_inactive or 429 quota_exceeded, we set a short-
        // lived `convertybot_widget_denied` transient. This trumps whatever
        // the plan snapshot says — useful because the snapshot cache can lag
        // behind reality for up to 60s after a Stripe cancellation, and a
        // customer reloading the page in that window would otherwise see
        // the widget reappear only to have the next message 403 again.
        $denied = get_transient('convertybot_widget_denied');
        if ($denied) {
            return false;
        }

        $snapshot = $this->get_plan_snapshot();

        // No snapshot (no API key, network error, malformed response) → fail open.
        if (!is_array($snapshot)) {
            return true;
        }

        // Inactive subscription: canceled (v2) / cancelled (v1) / expired.
        if (isset($snapshot['status'])) {
            $status = strtolower((string) $snapshot['status']);
            $inactive = array('canceled', 'cancelled', 'expired');
            if (in_array($status, $inactive, true)) {
                return false;
            }
        }

        // Explicit flag from the API (preferred when present).
        if (isset($snapshot['isActive']) && $snapshot['isActive'] === false) {
            return false;
        }

        // Quota exhausted: plan limit reached AND no pack credits left.
        if (isset($snapshot['quota']) && is_array($snapshot['quota'])) {
            $q = $snapshot['quota'];
            $limit = array_key_exists('conversationsLimit', $q) ? $q['conversationsLimit'] : null;
            $used  = isset($q['conversationsUsed']) ? (int) $q['conversationsUsed'] : 0;
            $extra = isset($q['extraConversations']) ? (int) $q['extraConversations'] : 0;

            // null limit means unlimited — never exhausted.
            if ($limit !== null && $used >= (int) $limit && $extra <= 0) {
                return false;
            }
        }

        return true;
    }

    /**
     * Fetch the cached plan snapshot, or refresh it from /api/merchant/plan.
     * Returns the plan object, or null if unavailable (fail-open).
     */
    private function get_plan_snapshot() {
        $cached = get_transient('convertybot_plan_snapshot');
        if (is_array($cached)) {
            return $cached;
        }

        $plugin = function_exists('convertybot') ? convertybot() : null;
        if (!$plugin) {
            return null;
        }

        $api_key_raw = isset($this->options['api_key']) ? $this->options['api_key'] : '';
        $api_key = method_exists($plugin, 'decrypt_api_key') ? $plugin->decrypt_api_key($api_key_raw) : $api_key_raw;
        if (empty($api_key)) {
            return null;
        }

        $api_url = method_exists($plugin, 'get_api_url') ? $plugin->get_api_url() : '';
        if (empty($api_url)) {
            return null;
        }

        $response = wp_remote_get($api_url . '/merchant/plan', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $api_key,
            ),
            'timeout' => 5,       // short timeout — pageview path
            'sslverify' => false,
        ));

        if (is_wp_error($response)) {
            // Cache a short negative marker so we don't retry on every pageview
            // during an outage. `true` passes the is_array check above as false
            // → fail-open branch runs.
            set_transient('convertybot_plan_snapshot_error', 1, 60);
            return null;
        }

        $code = wp_remote_retrieve_response_code($response);
        if ($code !== 200) {
            set_transient('convertybot_plan_snapshot_error', 1, 60);
            return null;
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $plan = is_array($body) && isset($body['plan']) && is_array($body['plan']) ? $body['plan'] : null;
        if (!$plan) {
            return null;
        }

        // v2.3.3 — 60-second TTL so plan changes from Stripe webhooks OR
        // the support backend propagate to the storefront widget within a
        // minute. 5-min TTL caused the "Powered by ConvertyBot" badge to
        // stay hidden for minutes after downgrading from Pro to Starter,
        // and the strategy-lock / widget-hide checks to lag on cancellation.
        set_transient('convertybot_plan_snapshot', $plan, 60);
        return $plan;
    }
    
    /**
     * Handle chat AJAX request
     */
    public function handle_chat() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $guest_id = isset($_POST['guest_id']) ? sanitize_text_field(wp_unslash($_POST['guest_id'])) : '';
        $message = isset($_POST['message']) ? sanitize_text_field(wp_unslash($_POST['message'])) : '';
        $raw_context = isset($_POST['context']) ? wp_unslash($_POST['context']) : array();
        $context = is_array($raw_context) ? $raw_context : array();

        if (empty($session_id) || empty($message)) {
            wp_send_json_error(esc_html__('Missing required parameters', 'convertybot'));
            return;
        }

        // Get plugin instance and API key
        $plugin = convertybot();
        $options = $plugin->get_options();

        // ✅ FIX: Determine user identifier based on login status
        // For logged-in users: use user_123 format
        // For guests: use guest_id
        $user_identifier = $guest_id;
        $user_name = null;
        $user_email = null;
        $effective_guest_id = $guest_id;

        // Get current user info to send to backend
        $user_info = array(
            'email' => 'anonymous',
            'name' => '',
            'id' => 0,
            'ip' => $this->get_user_ip()
        );

        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            $user_info = array(
                'email' => $current_user->user_email ?: 'anonymous',
                'name' => $current_user->display_name ?: '',
                'id' => $current_user->ID,
                'ip' => $this->get_user_ip()
            );

            // ✅ FIX: For logged-in users, use user_ID format as identifier
            $user_identifier = 'user_' . $current_user->ID;
            $user_name = $current_user->display_name ?: $current_user->user_login;
            $user_email = $current_user->user_email;
            // ✅ FIX: Don't send guest_id for logged-in users
            $effective_guest_id = null;
        }

        // Forward to backend API
        $api_url = $plugin->get_api_url();

        $response = wp_remote_post($api_url . '/chat', array(
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $options['api_key']
            ),
            'body' => json_encode(array(
                'session_id' => $session_id,
                // ✅ FIX: Only send guest_id for actual guests
                'guest_id' => $effective_guest_id,
                'message' => $message,
                // ✅ FIX: Send proper user identifier for logged-in users
                'userIdentifier' => $user_identifier,
                'effective_user_id' => $user_identifier,
                'userName' => $user_name,
                'userEmail' => $user_email,
                'user' => $user_info,
                'context' => array_merge($context, array(
                    'storeUrl' => get_site_url(),
                    'storeName' => get_bloginfo('name'),
                    'currentUrl' => $context['currentUrl'] ?? home_url(),
                    // ✅ FIX: Include user_data for session creation
                    'user_data' => is_user_logged_in() ? array(
                        'userId' => $user_identifier,
                        'userName' => $user_name,
                        'userEmail' => $user_email,
                        'isLoggedIn' => true
                    ) : null
                ))
            )),
            'timeout' => 30,
            'sslverify' => false  // Bypass SSL verification for self-signed certificate
        ));
        
        if (is_wp_error($response)) {
            wp_send_json_error(esc_html__('Failed to connect to AI service.', 'convertybot'));
            return;
        }

        $status_code = wp_remote_retrieve_response_code($response);
        $body_raw = wp_remote_retrieve_body($response);
        $body = json_decode($body_raw, true);

        // V2: surface 403 subscription_inactive / 429 quota_exceeded verbatim to the frontend
        // so the widget can hide itself or show a fallback message.
        if (in_array((int) $status_code, array(402, 403, 429), true)) {
            // v2.3.0 — drop the cached plan snapshot so the next pageview
            // re-fetches /merchant/plan, sees the denial, and hides the
            // widget entirely (see is_widget_available).
            delete_transient('convertybot_plan_snapshot');

            // v2.3.3 — also flip the hard-override "widget denied" flag so
            // is_widget_available() hides the widget even if the plan
            // snapshot refetch returns stale active-looking data (can happen
            // if the backend and plugin cache disagree for a moment, or if
            // /merchant/plan call fails and we fail-open on snapshot). Keep
            // it long enough to cover a realistic user reload cycle, short
            // enough to recover automatically after real reactivation.
            set_transient('convertybot_widget_denied', 1, 10 * MINUTE_IN_SECONDS);

            $error_code = is_array($body) && isset($body['code']) ? $body['code'] : (
                $status_code === 429 ? 'quota_exceeded' : 'subscription_inactive'
            );
            wp_send_json_error(array(
                'code' => $error_code,
                'status' => (int) $status_code,
                'message' => is_array($body) && isset($body['error']) ? $body['error'] : 'Service temporarily unavailable',
            ), (int) $status_code);
            return;
        }

        // v2.3.3 — on any successful /chat call, clear the denied flag. If
        // the merchant reactivated the subscription, this immediately
        // unblocks the widget for the next pageview without waiting for
        // the 10-minute transient TTL.
        if ((int) $status_code === 200) {
            delete_transient('convertybot_widget_denied');
        }

        if (!$body || !isset($body['success'])) {
            wp_send_json_error(esc_html__('Invalid response from AI service.', 'convertybot'));
            return;
        }

        if ($body['success']) {
            // ✅ FIX: Create WooCommerce coupons if returned by backend
            // Check BOTH direct path AND metadata path (backend may put coupons in either location)
            $coupons = null;

            if (!empty($body['data']['ai_response']['coupons'])) {
                $coupons = $body['data']['ai_response']['coupons'];
            } elseif (!empty($body['data']['ai_response']['metadata']['coupons'])) {
                $coupons = $body['data']['ai_response']['metadata']['coupons'];
            }

            if (!empty($coupons)) {
                $coupon_manager = ConvertyBot_Coupon_Manager::get_instance();

                foreach ($coupons as $coupon_data) {
                    $coupon_manager->create_coupon_from_backend($coupon_data);
                }
            }

            wp_send_json_success($body['data']);
        } else {
            $error = $body['error'] ?? 'Unknown error';
            wp_send_json_error(esc_html($error));
        }
    }
    
    /**
     * Handle start session AJAX request
     */
    public function handle_start_session() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }
        
        // Generate session ID
        $session_id = 'sess_' . wp_generate_uuid4();
        
        // Get user info if logged in
        $user_data = array();
        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            $user_data = array(
                'id' => $current_user->ID,
                'email' => $current_user->user_email,
                'name' => $current_user->display_name
            );
        }
        
        // Return session data
        wp_send_json_success(array(
            'session_id' => $session_id,
            'user_data' => $user_data,
            'timestamp' => current_time('c')
        ));
    }

    /**
     * v2.4.0 — Fetch a chat session's message history from the backend.
     * Triggered by the widget's loadSessionFromServer() fallback when
     * localStorage was wiped but the convertybot_session_id cookie still
     * holds a valid id (private window first refresh, ITP eviction, or
     * iframe storage partitioning).
     *
     * Calls the backend GET /api/chat/sessions/{id}/messages and returns
     * the messages array shaped for the widget's restoreMessages() loop.
     */
    public function handle_get_session_history() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        if (empty($session_id) || !preg_match('/^sess_[A-Za-z0-9_\-]+$/', $session_id)) {
            wp_send_json_error(esc_html__('Invalid session id', 'convertybot'));
            return;
        }

        $api_base = convertybot()->get_api_url();
        $options  = get_option('convertybot_options', array());
        $api_key  = '';
        if (!empty($options['api_key']) && method_exists(convertybot(), 'decrypt_api_key')) {
            $api_key = convertybot()->decrypt_api_key($options['api_key']);
        }

        // get_api_url() already includes the /api prefix.
        $url = rtrim($api_base, '/') . '/chat/sessions/' . rawurlencode($session_id) . '/messages';
        $response = wp_remote_get($url, array(
            'timeout' => 8,
            'headers' => array(
                'Accept'    => 'application/json',
                'X-API-Key' => $api_key,
            ),
        ));

        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            wp_send_json_error(esc_html__('History fetch failed', 'convertybot'));
            return;
        }

        // Backend shape: { success: true, data: [ { id, type, content, timestamp, ... } ], meta: ... }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        $messages = array();
        if (is_array($body)) {
            $raw = isset($body['data']) && is_array($body['data']) ? $body['data']
                 : (isset($body['messages']) && is_array($body['messages']) ? $body['messages'] : array());
            foreach ($raw as $m) {
                if (!is_array($m)) continue;
                $type = isset($m['type']) ? $m['type'] : (isset($m['role']) ? $m['role'] : 'user');
                $is_bot = ($type === 'assistant' || $type === 'bot');
                $messages[] = array(
                    'content'   => isset($m['content']) ? (string) $m['content'] : (isset($m['message']) ? (string) $m['message'] : ''),
                    'role'      => $type,
                    'type'      => $is_bot ? 'bot' : 'user',
                    'timestamp' => isset($m['timestamp']) ? (string) $m['timestamp'] : '',
                    'id'        => isset($m['id']) ? (string) $m['id'] : '',
                );
            }
        }

        wp_send_json_success(array('messages' => $messages));
    }

    /**
     * v2.4.5 — adds a product recommended in the chat to the visitor's cart.
     * POST: nonce, product_id (backend product id), product_url.
     */
    public function handle_add_to_cart() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(array('status' => 'error', 'message' => esc_html__('Invalid nonce', 'convertybot')));
            return;
        }
        $backend_id = isset($_POST['product_id']) ? sanitize_text_field(ConvertyBot_Chat_Cart::request_string(wp_unslash($_POST['product_id']))) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised after the string check
        $url        = isset($_POST['product_url']) ? esc_url_raw(ConvertyBot_Chat_Cart::request_string(wp_unslash($_POST['product_url']))) : ''; // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised after the string check
        $result     = ConvertyBot_Chat_Cart::add(ConvertyBot_Chat_Cart::product_id_from($backend_id, $url));
        if ('added' === $result['status'] || 'needs_options' === $result['status']) {
            wp_send_json_success($result);
        }
        wp_send_json_error($result);
    }

    /**
     * v2.4.5 — tells the chat which recommended products can be added straight to the cart.
     * POST: nonce, products[] of {id, url} (max 20). Answers one {status, url?} per product, same order.
     */
    public function handle_cart_status() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(array('status' => 'error', 'message' => esc_html__('Invalid nonce', 'convertybot')));
            return;
        }
        $items = isset($_POST['products']) && is_array($_POST['products']) ? array_slice(wp_unslash($_POST['products']), 0, 20) : array(); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- each field sanitised below
        $out   = array();
        foreach ($items as $item) {
            $item       = is_array($item) ? $item : array();
            $backend_id = isset($item['id']) ? sanitize_text_field(ConvertyBot_Chat_Cart::request_string($item['id'])) : '';
            $url        = isset($item['url']) ? esc_url_raw(ConvertyBot_Chat_Cart::request_string($item['url'])) : '';
            $out[]      = ConvertyBot_Chat_Cart::status(ConvertyBot_Chat_Cart::product_id_from($backend_id, $url));
        }
        wp_send_json_success($out);
    }

    /**
     * Handle get products AJAX request
     */
    public function handle_get_products() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $limit = isset($_POST['limit']) ? intval($_POST['limit']) : 10;
        $category = isset($_POST['category']) ? sanitize_text_field(wp_unslash($_POST['category'])) : '';
        
        $args = array(
            'post_type' => 'product',
            'posts_per_page' => $limit,
            'post_status' => 'publish'
        );
        
        if (!empty($category)) {
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'product_cat',
                    'field' => 'slug',
                    'terms' => $category
                )
            );
        }
        
        $products = get_posts($args);
        $product_data = array();
        
        foreach ($products as $product_post) {
            $product = wc_get_product($product_post->ID);
            if (!$product) continue;
            
            $product_data[] = array(
                'id' => $product->get_id(),
                'name' => $product->get_name(),
                'price' => $product->get_price(),
                'price_html' => $product->get_price_html(),
                'image' => wp_get_attachment_image_url($product->get_image_id(), 'medium'),
                'url' => get_permalink($product->get_id()),
                'in_stock' => $product->is_in_stock(),
                'short_description' => $product->get_short_description()
            );
        }
        
        wp_send_json_success($product_data);
    }
    
    /**
     * Handle track event AJAX request
     */
    public function handle_track_event() {
        // Verify nonce
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_send_json_error(esc_html__('Invalid nonce', 'convertybot'));
            return;
        }

        $event_type = isset($_POST['event_type']) ? sanitize_text_field(wp_unslash($_POST['event_type'])) : '';
        $raw_event_data = isset($_POST['event_data']) ? wp_unslash($_POST['event_data']) : array();
        $event_data = is_array($raw_event_data) ? $raw_event_data : array();
        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        
        // Track event (can be extended to send to analytics service)
        do_action('convertybot_track_event', $event_type, $event_data, $session_id);
        
        wp_send_json_success();
    }
    
    /**
     * Get chat configuration
     */
    public function get_chat_config() {
        return array(
            'enabled' => !empty($this->options['chatbot_enabled']),
            'api_key' => $this->options['api_key'] ?? '',
            'shop_url' => get_site_url(),
            'shop_name' => get_bloginfo('name')
        );
    }
    
    /**
     * Get user IP address with proper headers handling
     */
    private function get_user_ip() {
        // Check for IP from shared internet
        if (!empty($_SERVER['HTTP_CLIENT_IP'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_CLIENT_IP']));
        }
        // Check for IP passed from proxy
        elseif (!empty($_SERVER['HTTP_X_FORWARDED_FOR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['HTTP_X_FORWARDED_FOR']));
        }
        // Check for IP from remote address
        elseif (!empty($_SERVER['REMOTE_ADDR'])) {
            $ip = sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR']));
        }
        else {
            $ip = 'unknown';
        }

        // Handle comma-separated IPs (X-Forwarded-For can contain multiple IPs)
        if (strpos($ip, ',') !== false) {
            $ip = trim(explode(',', $ip)[0]);
        }

        // Validate IP address
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            $ip = 'unknown';
        }

        return $ip;
    }
}