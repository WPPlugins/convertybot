<?php
/**
 * Plugin Name: ConvertyBot
 * Description: An intelligent AI-powered sales assistant for WooCommerce that helps visitors discover products, provides personalized recommendations, and generates dynamic discount codes to boost sales.
 * Version: 2.4.5
 * Author: ConvertyBot, 2wstechnologies Team
 * Author URI: https://convertybot.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: convertybot
 * Domain Path: /languages
 * Requires at least: 5.0
 * Tested up to: 6.9
 * Requires PHP: 7.2
 * WC requires at least: 5.0
 * WC tested up to: 8.5
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Check PHP version compatibility
if (version_compare(PHP_VERSION, '7.2', '<')) {
    add_action('admin_notices', 'convertybot_php_version_notice');
    return;
}

/**
 * Display PHP version notice
 */
function convertybot_php_version_notice() {
    echo '<div class="notice notice-error"><p>';
    echo sprintf(
        /* translators: %s: PHP version number */
        esc_html__('ConvertyBot requires PHP version 7.2 or higher. You are running PHP %s. Please contact your hosting provider to upgrade PHP.', 'convertybot'),
        esc_html(PHP_VERSION)
    );
    echo '</p></div>';
}

// Define plugin constants
define('CONVERTYBOT_VERSION', '2.4.5');
define('CONVERTYBOT_PLUGIN_URL', plugin_dir_url(__FILE__));
define('CONVERTYBOT_PLUGIN_PATH', plugin_dir_path(__FILE__));
define('CONVERTYBOT_PLUGIN_FILE', __FILE__);

/**
 * Main plugin class
 */
class ConvertyBotChatbot {
    
    /**
     * Single instance of the plugin
     */
    private static $instance = null;
    
    /**
     * Plugin options
     */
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
        $this->init_hooks();
        $this->load_dependencies();
    }
    
    /**
     * Initialize hooks
     */
    private function init_hooks() {
        register_activation_hook(__FILE__, array($this, 'activate'));
        register_deactivation_hook(__FILE__, array($this, 'deactivate'));
        register_uninstall_hook(__FILE__, array('ConvertyBotChatbot', 'uninstall'));
        
        add_action('plugins_loaded', array($this, 'init'));
        // v2.4.5 — bundled translations (French storefront chat texts).
        add_action('init', array($this, 'load_textdomain'));
    }

    /**
     * Loads translations from the plugin's languages folder.
     */
    public function load_textdomain() {
        // fr_CA, fr_BE, fr_CH… use the bundled fr_FR file.
        add_filter('plugin_locale', array('ConvertyBot_I18n', 'filter_plugin_locale'), 10, 2);
        load_plugin_textdomain('convertybot', false, dirname(plugin_basename(__FILE__)) . '/languages');
    }
    
    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-database.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-admin.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-frontend.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-chat-cart.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-i18n.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-api.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-analytics.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-coupon-manager.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-product-sync.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-tracking.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-tracking-enhanced.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-profile.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-consent-banner.php';
        // v2.3.0 — first-run onboarding tour
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-onboarding.php';
        ConvertyBot_Onboarding::instance();
    }
    
    /**
     * Initialize plugin
     */
    public function init() {
        // Check if WooCommerce is active
        if (!class_exists('WooCommerce')) {
            add_action('admin_notices', array($this, 'woocommerce_missing_notice'));
            return;
        }

        // Migrate old option name if exists (backward compatibility)
        $this->migrate_options();

        // Initialize components
        ConvertyBot_Database::get_instance();
        ConvertyBot_Admin::get_instance();
        ConvertyBot_Frontend::get_instance();
        ConvertyBot_API::get_instance();
        ConvertyBot_Analytics::get_instance();
        ConvertyBot_Coupon_Manager::get_instance();
        ConvertyBot_Product_Sync::get_instance();
        ConvertyBot_User_Tracking::get_instance();
        ConvertyBot_User_Tracking_Enhanced::get_instance(); // Initialize enhanced tracking SDK
        ConvertyBot_Consent_Banner::get_instance(); // Initialize GDPR consent banner

        // Load plugin options
        $this->options = get_option('convertybot_options', array());
    }
    
    /**
     * Migrate options from old name to new name (backward compatibility)
     * Old name: 'convertybot_chatbot_options' -> New name: 'convertybot_options'
     */
    private function migrate_options() {
        // Check for old option name (from previous versions)
        $old_option_name = 'convertybot' . '_chatbot_options'; // Split to avoid auto-replace
        $old_options = get_option($old_option_name);
        $new_options = get_option('convertybot_options');

        // If old options exist and new options don't, migrate
        if ($old_options !== false && $new_options === false) {
            update_option('convertybot_options', $old_options);
            delete_option($old_option_name);
        }

        // Also migrate version option
        $old_version_name = 'convertybot' . '_chatbot_version';
        $old_version = get_option($old_version_name);
        if ($old_version !== false) {
            update_option('convertybot_version', $old_version);
            delete_option($old_version_name);
        }
    }

    /**
     * Plugin activation
     */
    public function activate() {
        // Ensure database class is loaded
        if (!class_exists('ConvertyBot_Database')) {
            require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-database.php';
        }

        // Create database tables
        ConvertyBot_Database::create_tables();

        // Set default options
        $default_options = array(
            'background_color' => '#ffffff',
            'secondary_color' => '#040404',
            'accent_color' => '#2a2a2a',
            'header_text' => __('Hello! How can I help you find the perfect product?', 'convertybot'),
            'button_text' => __('Chat with AI Assistant', 'convertybot'),
            'shop_url' => get_site_url(),
            'shop_name' => get_bloginfo('name'),
            'shop_email' => get_option('admin_email'),
            'subscription_status' => 'trial', // trial, active, past_due, expired, cancelled
            'subscription_tier' => 'free_trial', // free_trial, starter, growth, pro, business, enterprise
            'trial_ends_at' => gmdate('Y-m-d H:i:s', strtotime('+14 days')),
            'chatbot_enabled' => true,
            'auto_open' => false,
            'show_on_pages' => array('shop', 'product', 'cart'),
            'engagement_tracking' => true,
            'show_cookie_consent' => false, // Disable by default (tracking with implied consent)
            'api_url' => 'https://api.convertybot.com/api', // Backend API URL (configurable)
            'setup_completed' => false,
            'last_sync' => null,
            'total_products' => 0,

            // PERSONA & UX OPTIONS
            'chatbot_name' => 'Gabriel',
            'chatbot_persona' => 'friendly', // friendly, professional, casual, expert
            'chatbot_gender' => 'male', // male, female, neutral
            'welcome_message' => __("Hi there! I'm Gabriel, your personal shopping assistant. How can I help you find the perfect product today?", 'convertybot'),
            'typing_speed' => 'normal', // slow, normal, fast
            'sound_enabled' => true,
            'sound_volume' => 0.5, // 0.0 to 1.0
            'show_timestamps' => true,
            'show_typing_indicator' => true,
            'conversation_persistence' => true,
            'emoji_reactions' => true,
            'show_online_status' => true,
            'response_suggestions' => true,
            'theme_mode' => 'auto', // light, dark, auto
            'engagement_level' => 4, // Legacy 1-7 integer (kept for BC). New model: enabled_strategies array.
            'enabled_strategies' => array('ghost'), // New model: ghost, host, guide, advisor, hunter, closer, blitz
        );

        // FIXED: Preserve existing options on re-activation (don't destroy user settings)
        $existing_options = get_option('convertybot_options', array());

        if (empty($existing_options) || !is_array($existing_options)) {
            // Fresh install — generate API key and use all defaults
            $api_key = $this->generate_api_key();
            $default_options['api_key'] = $this->encrypt_api_key($api_key);
            update_option('convertybot_options', $default_options);

            // Sync backend_url for engagement tracking SDK
            update_option('convertybot_backend_url', $default_options['api_url']);

            // Register with backend (fresh install)
            $this->options = $default_options;
            $this->register_shop_automatically();

            // v2.3.0 — seed the onboarding tour flag so the new admin sees
            // the welcome modal on their next page load.
            if (class_exists('ConvertyBot_Onboarding')) {
                ConvertyBot_Onboarding::mark_fresh_install();
            } else {
                require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-onboarding.php';
                ConvertyBot_Onboarding::mark_fresh_install();
            }
        } else {
            // Existing install — merge defaults (add missing keys) but keep user values
            // array_merge: $default_options first so $existing_options overrides
            $merged = array_merge($default_options, $existing_options);

            // Always update shop_url in case the site was moved
            $merged['shop_url'] = get_site_url();

            // Generate API key ONLY if one doesn't exist
            if (empty($merged['api_key'])) {
                $api_key = $this->generate_api_key();
                $merged['api_key'] = $this->encrypt_api_key($api_key);
            }

            // Always re-register with backend on reactivation
            // The backend /v1/shops/register is idempotent:
            //   - same URL + same key → returns existing shop_id
            //   - same URL + different key → updates the key
            //   - new URL → creates new shop
            $merged['shop_registered'] = false;
            update_option('convertybot_options', $merged);

            // Sync backend_url option for engagement tracking SDK
            update_option('convertybot_backend_url', $merged['api_url']);

            // Re-register with backend (loads fresh options)
            $this->options = $merged;
            $this->register_shop_automatically();
        }
        
        // Flush rewrite rules
        flush_rewrite_rules();
    }
    
    /**
     * Plugin deactivation
     */
    public function deactivate() {
        // Clear scheduled events
        wp_clear_scheduled_hook('convertybot_sync_products');
        wp_clear_scheduled_hook('convertybot_cleanup_sessions');

        // v2.3.3 — tell the backend to disable every active coupon rule
        // for this shop. Without this, rules lived on server-side forever
        // even though the WP admin UI was dead, so the bot kept offering
        // discounts on an uninstalled plugin. Best-effort: a network hiccup
        // here must not block deactivation (merchant would be stuck).
        $this->disable_backend_coupon_rules_on_deactivate();

        // v2.4.4 — notify the backend so it marks the shop as uninstalled
        // (isActive=false, uninstalledAt timestamped) AND fires the
        // operator alert email. Best-effort + short timeout — a slow API
        // or network must NOT block deactivation, otherwise the merchant
        // is stuck with the plugin half-disabled.
        $this->notify_backend_uninstall();

        // Flush rewrite rules
        flush_rewrite_rules();
    }

    /**
     * v2.4.4 — POST /api/v1/shops/uninstall on plugin deactivation.
     * Logs on failure but never blocks WP from completing the deactivation.
     */
    private function notify_backend_uninstall() {
        try {
            $options = $this->options ?: get_option('convertybot_options', array());
            $api_key = '';
            if (!empty($options['api_key']) && method_exists($this, 'decrypt_api_key')) {
                $api_key = $this->decrypt_api_key($options['api_key']);
            }
            if (empty($api_key)) {
                return; // not registered yet — nothing to notify
            }

            $url = $this->get_api_url() . '/v1/shops/uninstall';
            wp_remote_post($url, array(
                'timeout' => 5,
                'blocking' => true, // we want to know if it succeeded, but bail fast
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $api_key,
                ),
                'body' => wp_json_encode(array(
                    'reason' => 'plugin_deactivated',
                    'plugin_version' => defined('CONVERTYBOT_VERSION') ? CONVERTYBOT_VERSION : null,
                )),
            ));
        } catch (\Throwable $e) {
            // Silent — the merchant must always be able to deactivate.
        }
    }

    /**
     * v2.3.3 — fire a synchronous POST to /api/coupons/rules/disable-all
     * using the stored API key. Logs on failure but never blocks.
     */
    private function disable_backend_coupon_rules_on_deactivate() {
        try {
            $api_url = $this->get_api_url();
            $opts = get_option('convertybot_options', array());
            $raw_key = isset($opts['api_key']) ? $opts['api_key'] : '';
            $api_key = method_exists($this, 'decrypt_api_key') ? $this->decrypt_api_key($raw_key) : $raw_key;
            if (empty($api_url) || empty($api_key)) return;

            wp_remote_post($api_url . '/coupons/rules/disable-all', array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key'    => $api_key,
                ),
                'body'      => '{}',
                'timeout'   => 8,
                'sslverify' => false,
                'blocking'  => true, // fire synchronously — it's a one-shot on deactivate
            ));
        } catch (Exception $e) {
            error_log('ConvertyBot: coupon-rule disable-all failed on deactivate — ' . $e->getMessage());
        }
    }
    
    /**
     * Plugin uninstall
     */
    public static function uninstall() {
        // Remove database tables
        ConvertyBot_Database::drop_tables();

        // Remove options
        delete_option('convertybot_options');
        delete_option('convertybot_chatbot_version');
        
        // Clear any cached data
        wp_cache_flush();
    }
    
    /**
     * WooCommerce missing notice
     */
    public function woocommerce_missing_notice() {
        ?>
        <div class="notice notice-error">
            <p><?php esc_html_e('ConvertyBot requires WooCommerce to be installed and active.', 'convertybot'); ?></p>
        </div>
        <?php
    }
    
    /**
     * Get plugin options (decrypt API key on access)
     */
    public function get_options() {
        $options = $this->options;
        if (isset($options['api_key'])) {
            $options['api_key'] = $this->decrypt_api_key($options['api_key']);
        }
        return $options;
    }
    
    /**
     * Update plugin options (encrypt API key before storing)
     */
    public function update_options($new_options) {
        // Encrypt API key if it's being updated
        if (isset($new_options['api_key'])) {
            $new_options['api_key'] = $this->encrypt_api_key($new_options['api_key']);
        }

        // Always read fresh from DB to avoid overwriting fields saved by other code paths
        $this->options = array_merge(get_option('convertybot_options', array()), $new_options);
        update_option('convertybot_options', $this->options);
    }
    
    /**
     * Get API URL for backend
     */
    public function get_api_url() {
        // Read from saved options — allows changing backend URL from admin
        $options = $this->options ?: get_option('convertybot_options', array());
        $url = isset($options['api_url']) && !empty($options['api_url'])
            ? $options['api_url']
            : 'https://api.convertybot.com/api';
        return rtrim($url, '/');
    }
    
    /**
     * Generate cryptographically secure API key for shop
     */
    private function generate_api_key() {
        $prefix = 'sk_live_';
        
        // Use multiple entropy sources for maximum security
        $timestamp = time();
        $microtime = microtime(true);
        $random_data = random_bytes(48); // Increased to 384 bits
        $shop_hash = hash('sha256', get_site_url() . get_option('admin_email') . wp_salt());
        $server_unique = isset($_SERVER['SERVER_NAME']) ? sanitize_text_field(wp_unslash($_SERVER['SERVER_NAME'])) : 'localhost';
        
        // Combine all entropy sources
        $combined_entropy = $timestamp . $microtime . $random_data . $shop_hash . $server_unique;
        
        // Generate final secure key using SHA-256
        $secure_key = hash('sha256', $combined_entropy);
        
        return $prefix . $secure_key;
    }
    
    /**
     * Automatically register shop with backend (called during activation and re-registration)
     */
    private function register_shop_automatically() {
        $options = get_option('convertybot_options', array());

        // Skip if already registered
        if (!empty($options['shop_registered'])) {
            return;
        }

        // Decrypt API key for sending to backend
        $decrypted_api_key = $this->decrypt_api_key($options['api_key']);

        $data = array(
            'api_key' => $decrypted_api_key,
            'shop_url' => isset($options['shop_url']) ? $options['shop_url'] : get_site_url(),
            'shop_name' => isset($options['shop_name']) ? $options['shop_name'] : get_bloginfo('name'),
            'shop_email' => isset($options['shop_email']) ? $options['shop_email'] : get_option('admin_email'),
            'woocommerce_version' => class_exists('WooCommerce') ? WC()->version : 'N/A',
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => CONVERTYBOT_VERSION,
            'timezone' => wp_timezone_string(),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'language' => get_locale()
        );

        // Try to register with backend — use blocking request to confirm success
        $response = wp_remote_post($this->get_api_url() . '/v1/shops/register', array(
            'method' => 'POST',
            'timeout' => 15,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $decrypted_api_key
            ),
            'body' => wp_json_encode($data),
            'sslverify' => false
        ));

        // Only mark as registered if we got a successful response
        if (!is_wp_error($response)) {
            $body = json_decode(wp_remote_retrieve_body($response), true);
            if ($body && isset($body['success']) && $body['success']) {
                $options['shop_registered'] = true;
                if (isset($body['shop_id'])) {
                    $options['shop_id'] = $body['shop_id'];
                }
                update_option('convertybot_options', $options);
            }
        }
    }

    /**
     * Register shop with SaaS backend
     */
    public function register_shop() {
        $options = $this->get_options();

        $data = array(
            'api_key' => $options['api_key'],
            'shop_url' => isset($options['shop_url']) ? $options['shop_url'] : get_site_url(),
            'shop_name' => isset($options['shop_name']) ? $options['shop_name'] : get_bloginfo('name'),
            'shop_email' => isset($options['shop_email']) ? $options['shop_email'] : get_option('admin_email'),
            'woocommerce_version' => class_exists('WooCommerce') ? WC()->version : 'N/A',
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => CONVERTYBOT_VERSION,
            'timezone' => wp_timezone_string(),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'language' => get_locale()
        );

        $register_url = $this->get_api_url() . '/v1/shops/register';

        $response = wp_remote_post($register_url, array(
            'method' => 'POST',
            'timeout' => 45,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $options['api_key']
            ),
            'body' => wp_json_encode($data),
            'sslverify' => false
        ));

        if (!is_wp_error($response)) {
            $body = json_decode(wp_remote_retrieve_body($response), true);

            // Backend returns shop_id on success (201), key-update (200), or already-registered (400)
            if ($body && isset($body['shop_id'])) {
                $this->update_options(array(
                    'shop_registered' => true,
                    'shop_id' => $body['shop_id']
                ));
                return true;
            }
        }

        return false;
    }
    
    /**
     * Regenerate API key (if lost or compromised)
     */
    public function regenerate_api_key() {
        $old_key = $this->options['api_key'];
        $new_key = $this->generate_api_key();
        
        // Notify backend about key change
        $response = wp_remote_post($this->get_api_url() . '/v1/shops/regenerate-key', array(
            'method' => 'POST',
            'timeout' => 45,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $old_key
            ),
            'body' => json_encode(array(
                'new_api_key' => $new_key,
                'shop_url' => $this->options['shop_url']
            ))
        ));
        
        if (!is_wp_error($response)) {
            $this->update_options(array('api_key' => $new_key));
            return $new_key;
        }
        
        return false;
    }
    
    /**
     * Encrypt API key using WordPress salt
     */
    private function encrypt_api_key($api_key) {
        if (empty($api_key)) {
            return $api_key;
        }
        
        // Use WordPress salt for encryption key
        $key = wp_salt('auth');
        $method = 'AES-256-CBC';
        
        // Generate a random IV
        $iv = openssl_random_pseudo_bytes(openssl_cipher_iv_length($method));
        
        // Encrypt the API key
        $encrypted = openssl_encrypt($api_key, $method, $key, 0, $iv);
        
        // Return base64 encoded: IV + encrypted data
        return base64_encode($iv . $encrypted);
    }
    
    /**
     * Decrypt API key using WordPress salt
     */
    public function decrypt_api_key($encrypted_api_key) {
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
}

// Initialize plugin
function convertybot() {
    return ConvertyBotChatbot::get_instance();
}

// Backward compatibility alias
function convertybot_chatbot() {
    return convertybot();
}

// Start the plugin
convertybot();