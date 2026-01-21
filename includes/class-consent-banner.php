<?php
/**
 * GDPR Cookie Consent Banner
 * Compliant with EU GDPR, UK GDPR, and California CCPA
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Consent_Banner {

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
        $this->init_hooks();
    }

    private function init_hooks() {
        // Only show banner on frontend
        if (!is_admin()) {
            add_action('wp_enqueue_scripts', array($this, 'enqueue_assets'));
            add_action('wp_footer', array($this, 'render_consent_banner'), 999);
        }

        // AJAX handlers
        add_action('wp_ajax_convertybot_save_consent', array($this, 'handle_save_consent'));
        add_action('wp_ajax_nopriv_convertybot_save_consent', array($this, 'handle_save_consent'));

        add_action('wp_ajax_convertybot_get_consent', array($this, 'handle_get_consent'));
        add_action('wp_ajax_nopriv_convertybot_get_consent', array($this, 'handle_get_consent'));
    }

    public function enqueue_assets() {
        // Skip if banner is disabled in settings
        if (!$this->is_banner_enabled()) {
            return;
        }

        // Skip if consent already given
        if ($this->has_consent_cookie()) {
            return;
        }

        wp_enqueue_style(
            'convertybot-consent-banner',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/consent-banner.css',
            array(),
            CONVERTYBOT_VERSION
        );

        wp_enqueue_script(
            'convertybot-consent-banner',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/consent-banner.js',
            array('jquery'),
            CONVERTYBOT_VERSION,
            true
        );

        wp_localize_script('convertybot-consent-banner', 'convertyBotConsent', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('convertybot_consent_nonce'),
            'privacyPolicyUrl' => get_privacy_policy_url(),
            'cookiePolicyUrl' => get_option('convertybot_cookie_policy_url', get_privacy_policy_url()),
            'siteName' => get_bloginfo('name')
        ));
    }

    public function render_consent_banner() {
        // Skip if banner is disabled in settings
        if (!$this->is_banner_enabled()) {
            return;
        }

        // Skip if consent already given
        if ($this->has_consent_cookie()) {
            return;
        }

        $privacy_url = get_privacy_policy_url();
        $cookie_url = get_option('convertybot_cookie_policy_url', $privacy_url);
        $site_name = get_bloginfo('name');

        ?>
        <div id="convertybot-consent-banner" class="ai-consent-banner" role="dialog" aria-live="polite" aria-label="<?php esc_attr_e('Cookie consent banner', 'convertybot'); ?>">
            <div class="ai-consent-overlay"></div>
            <div class="ai-consent-modal">
                <div class="ai-consent-header">
                    <h2>🍪 <?php esc_html_e('Cookie Preferences', 'convertybot'); ?></h2>
                    <p><?php
                        echo sprintf(
                            esc_html__('We use cookies to enhance your browsing experience, serve personalized content, and analyze our traffic. By clicking "Accept All", you consent to our use of cookies.', 'convertybot'),
                            esc_html($site_name)
                        );
                    ?></p>
                </div>

                <div class="ai-consent-body">
                    <div class="ai-consent-category">
                        <div class="ai-consent-category-header">
                            <label class="ai-consent-switch">
                                <input type="checkbox" id="consent-essential" checked disabled>
                                <span class="ai-consent-slider"></span>
                            </label>
                            <div class="ai-consent-category-info">
                                <h3><?php esc_html_e('Essential Cookies', 'convertybot'); ?> <span class="required"><?php esc_html_e('(Required)', 'convertybot'); ?></span></h3>
                                <p><?php esc_html_e('These cookies are necessary for the website to function and cannot be switched off. They are usually only set in response to actions made by you such as setting your privacy preferences or filling in forms.', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="ai-consent-category">
                        <div class="ai-consent-category-header">
                            <label class="ai-consent-switch">
                                <input type="checkbox" id="consent-functional" checked>
                                <span class="ai-consent-slider"></span>
                            </label>
                            <div class="ai-consent-category-info">
                                <h3><?php esc_html_e('Functional Cookies', 'convertybot'); ?></h3>
                                <p><?php esc_html_e('These cookies enable enhanced functionality and personalization, such as remembering your preferences and chat history.', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="ai-consent-category">
                        <div class="ai-consent-category-header">
                            <label class="ai-consent-switch">
                                <input type="checkbox" id="consent-analytics" checked>
                                <span class="ai-consent-slider"></span>
                            </label>
                            <div class="ai-consent-category-info">
                                <h3><?php esc_html_e('Analytics Cookies', 'convertybot'); ?></h3>
                                <p><?php esc_html_e('These cookies help us understand how visitors interact with our website. All information is aggregated and anonymized.', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="ai-consent-category">
                        <div class="ai-consent-category-header">
                            <label class="ai-consent-switch">
                                <input type="checkbox" id="consent-marketing">
                                <span class="ai-consent-slider"></span>
                            </label>
                            <div class="ai-consent-category-info">
                                <h3><?php esc_html_e('Marketing Cookies', 'convertybot'); ?></h3>
                                <p><?php esc_html_e('These cookies track your online activity to help advertisers deliver more relevant advertising or to limit how many times you see an ad.', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>

                    <div class="ai-consent-category">
                        <div class="ai-consent-category-header">
                            <label class="ai-consent-switch">
                                <input type="checkbox" id="consent-personalization" checked>
                                <span class="ai-consent-slider"></span>
                            </label>
                            <div class="ai-consent-category-info">
                                <h3><?php esc_html_e('Personalization Cookies', 'convertybot'); ?></h3>
                                <p><?php esc_html_e('These cookies allow us to provide personalized product recommendations and shopping assistance based on your preferences.', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="ai-consent-footer">
                    <div class="ai-consent-links">
                        <?php if ($privacy_url): ?>
                            <a href="<?php echo esc_url($privacy_url); ?>" target="_blank" rel="noopener">
                                <?php esc_html_e('Privacy Policy', 'convertybot'); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($cookie_url): ?>
                            <a href="<?php echo esc_url($cookie_url); ?>" target="_blank" rel="noopener">
                                <?php esc_html_e('Cookie Policy', 'convertybot'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                    <div class="ai-consent-actions">
                        <button type="button" class="ai-consent-btn ai-consent-btn-reject" id="ai-consent-reject">
                            <?php esc_html_e('Reject Non-Essential', 'convertybot'); ?>
                        </button>
                        <button type="button" class="ai-consent-btn ai-consent-btn-custom" id="ai-consent-save">
                            <?php esc_html_e('Save Preferences', 'convertybot'); ?>
                        </button>
                        <button type="button" class="ai-consent-btn ai-consent-btn-accept" id="ai-consent-accept">
                            <?php esc_html_e('Accept All', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>

        <!-- Consent Settings Button (always visible) -->
        <button id="ai-consent-settings-btn" class="ai-consent-settings-btn" aria-label="<?php esc_attr_e('Cookie Settings', 'convertybot'); ?>">
            🍪 <?php esc_html_e('Cookies', 'convertybot'); ?>
        </button>
        <?php
    }

    public function handle_save_consent() {
        check_ajax_referer('convertybot_consent_nonce', 'nonce');

        $consent_data = array(
            'essential' => true, // Always true
            'functional' => isset($_POST['functional']) ? (bool) sanitize_text_field(wp_unslash($_POST['functional'])) : false,
            'analytics' => isset($_POST['analytics']) ? (bool) sanitize_text_field(wp_unslash($_POST['analytics'])) : false,
            'marketing' => isset($_POST['marketing']) ? (bool) sanitize_text_field(wp_unslash($_POST['marketing'])) : false,
            'personalization' => isset($_POST['personalization']) ? (bool) sanitize_text_field(wp_unslash($_POST['personalization'])) : false,
            'advertising' => isset($_POST['advertising']) ? (bool) sanitize_text_field(wp_unslash($_POST['advertising'])) : false,
            'timestamp' => time(),
            'version' => '1.0.0'
        );

        // Set cookie (1 year expiration)
        setcookie(
            'convertybot_consent',
            json_encode($consent_data),
            time() + (365 * 24 * 60 * 60),
            '/',
            '',
            is_ssl(),
            true // httponly
        );

        // Save to user meta if logged in
        if (is_user_logged_in()) {
            $user_id = get_current_user_id();
            update_user_meta($user_id, 'convertybot_consent', 'yes');
            update_user_meta($user_id, 'convertybot_consent_details', $consent_data);
            update_user_meta($user_id, 'convertybot_consent_timestamp', time());
            update_user_meta($user_id, 'convertybot_functional_consent', $consent_data['functional'] ? 'yes' : 'no');
            update_user_meta($user_id, 'convertybot_analytics_consent', $consent_data['analytics'] ? 'yes' : 'no');
            update_user_meta($user_id, 'convertybot_marketing_consent', $consent_data['marketing'] ? 'yes' : 'no');
            update_user_meta($user_id, 'convertybot_personalization_consent', $consent_data['personalization'] ? 'yes' : 'no');
            update_user_meta($user_id, 'convertybot_advertising_consent', $consent_data['advertising'] ? 'yes' : 'no');
        }

        wp_send_json_success(array(
            'message' => esc_html__('Cookie preferences saved successfully', 'convertybot'),
            'consent' => $consent_data
        ));
    }

    public function handle_get_consent() {
        $consent = $this->get_consent_data();
        wp_send_json_success($consent);
    }

    private function has_consent_cookie() {
        return isset($_COOKIE['convertybot_consent']);
    }

    /**
     * Check if the cookie consent banner should be displayed
     * @return bool
     */
    private function is_banner_enabled() {
        $options = get_option('convertybot_options', array());
        return isset($options['show_cookie_consent']) && $options['show_cookie_consent'] === true;
    }

    /**
     * Check if consent should be implied (banner disabled = automatic consent)
     * @return bool
     */
    public function is_implied_consent() {
        return !$this->is_banner_enabled();
    }

    private function get_consent_data() {
        // If banner is disabled, return implied consent (all tracking allowed)
        if ($this->is_implied_consent()) {
            return array(
                'essential' => true,
                'functional' => true,
                'analytics' => true,
                'marketing' => true,
                'personalization' => true,
                'advertising' => false, // Keep advertising off by default
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
                'version' => '1.0.0',
                'implied' => true // Flag to indicate this is implied consent
            );
        }

        if (isset($_COOKIE['convertybot_consent'])) {
            return json_decode(sanitize_text_field(wp_unslash($_COOKIE['convertybot_consent'])), true);
        }

        // Default: no consent given yet
        return array(
            'essential' => true,
            'functional' => false,
            'analytics' => false,
            'marketing' => false,
            'personalization' => false,
            'advertising' => false,
            'timestamp' => null,
            'version' => '1.0.0'
        );
    }
}
