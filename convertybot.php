<?php
/**
 * Plugin Name: ConvertyBot
 * Description: An intelligent AI-powered sales assistant for WooCommerce that helps visitors discover products, provides personalized recommendations, and generates dynamic discount codes to boost sales.
 * Version: 1.0.15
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
define('CONVERTYBOT_VERSION', '1.0.15');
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
    }
    
    /**
     * Load plugin dependencies
     */
    private function load_dependencies() {
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-database.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-admin.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-frontend.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-api.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-analytics.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-coupon-manager.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-product-sync.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-tracking.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-tracking-enhanced.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-user-profile.php';
        require_once CONVERTYBOT_PLUGIN_PATH . 'includes/class-consent-banner.php';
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
        
        // Generate unique API key for this shop
        $api_key = $this->generate_api_key();
        
        // Set default options
        $default_options = array(
            'background_color' => '#ffffff',
            'secondary_color' => '#040404',
            'accent_color' => '#2a2a2a',
            'header_text' => __('Hello! How can I help you find the perfect product?', 'convertybot'),
            'button_text' => __('Chat with AI Assistant', 'convertybot'),
            'api_key' => $this->encrypt_api_key($api_key),
            'shop_url' => get_site_url(),
            'shop_name' => get_bloginfo('name'),
            'shop_email' => get_option('admin_email'),
            'subscription_status' => 'trial', // trial, active, expired
            'subscription_tier' => 'free', // free, starter, professional, enterprise
            'trial_ends_at' => gmdate('Y-m-d H:i:s', strtotime('+14 days')),
            'chatbot_enabled' => true,
            'auto_open' => false,
            'show_on_pages' => array('shop', 'product', 'cart'),
            'engagement_tracking' => true,
            'show_cookie_consent' => false, // Disable by default (tracking with implied consent)
            'setup_completed' => false,
            'last_sync' => null,
            'total_products' => 0,
            
            // NEW PERSONA & UX OPTIONS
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
        );
        
        update_option('convertybot_options', $default_options);
        
        // Automatically register the shop with backend
        $this->register_shop_automatically();
        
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
        
        // Flush rewrite rules
        flush_rewrite_rules();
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
        
        $this->options = array_merge($this->options, $new_options);
        update_option('convertybot_options', $this->options);
    }
    
    /**
     * Get API URL for backend
     */
    public function get_api_url() {
        // Use HTTPS - Nginx handles SSL and proxies to Node.js backend
        return 'https://api.convertybot.com/api';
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
     * Automatically register shop with backend (called during activation)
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
            'shop_url' => $options['shop_url'],
            'shop_name' => $options['shop_name'],
            'shop_email' => $options['shop_email'],
            'woocommerce_version' => class_exists('WooCommerce') ? WC()->version : 'N/A',
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => CONVERTYBOT_VERSION,
            'timezone' => wp_timezone_string(),
            'currency' => function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD',
            'language' => get_locale()
        );
        
        // Try to register with backend (don't fail activation if this fails)
        wp_remote_post($this->get_api_url() . '/v1/shops/register', array(
            'method' => 'POST',
            'timeout' => 15,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $decrypted_api_key
            ),
            'body' => json_encode($data),
            'blocking' => false // Don't wait for response to avoid slowing down activation
        ));
        
        // Mark as registration attempted
        $options['shop_registered'] = true;
        update_option('convertybot_options', $options);
    }

    /**
     * Register shop with SaaS backend
     */
    public function register_shop() {
        $options = $this->get_options();

        $data = array(
            'api_key' => $options['api_key'],
            'shop_url' => $options['shop_url'],
            'shop_name' => $options['shop_name'],
            'shop_email' => $options['shop_email'],
            'woocommerce_version' => WC()->version,
            'wordpress_version' => get_bloginfo('version'),
            'plugin_version' => CONVERTYBOT_VERSION,
            'timezone' => wp_timezone_string(),
            'currency' => get_woocommerce_currency(),
            'language' => get_locale()
        );

        // FIXED: Use get_api_url() instead of hardcoded URL
        $register_url = $this->get_api_url() . '/v1/shops/register';

        $response = wp_remote_post($register_url, array(
            'method' => 'POST',
            'timeout' => 45,
            'headers' => array(
                'Content-Type' => 'application/json',
                'X-API-Key' => $options['api_key']
            ),
            'body' => json_encode($data),
            'sslverify' => false // Allow self-signed certificates
        ));

        if (!is_wp_error($response)) {
            $body = json_decode(wp_remote_retrieve_body($response), true);

            if ($body && isset($body['success']) && $body['success'] && isset($body['shop_id'])) {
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