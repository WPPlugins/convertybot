<?php
/**
 * User Profile Management Class
 * Handles long-term customer data and WooCommerce integration
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_User_Profile {
    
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
        // Hook into WooCommerce order completion
        add_action('woocommerce_order_status_completed', array($this, 'track_purchase'), 10, 1);
        add_action('woocommerce_thankyou', array($this, 'track_purchase_intent'), 10, 1);

        // Hook into session end to save summary
        add_action('wp_ajax_convertybot_end_session', array($this, 'save_session_summary'));
        add_action('wp_ajax_nopriv_convertybot_end_session', array($this, 'save_session_summary'));

        // Hook for guest data migration (AJAX)
        add_action('wp_ajax_convertybot_migrate_guest_data', array($this, 'migrate_guest_data'));
        add_action('wp_ajax_nopriv_convertybot_migrate_guest_data', array($this, 'migrate_guest_data'));

        // ✅ CRITICAL: Auto-trigger migration on user login/registration
        add_action('wp_login', array($this, 'on_user_login'), 10, 2);
        add_action('user_register', array($this, 'on_user_register'), 10, 1);
        add_action('woocommerce_created_customer', array($this, 'on_woocommerce_customer_created'), 10, 3);
    }

    /**
     * ✅ CRITICAL: Handle user login - migrate guest data to user account
     * This is called when an existing user logs in
     */
    public function on_user_login($user_login, $user) {
        $this->trigger_guest_migration($user->ID);
    }

    /**
     * ✅ CRITICAL: Handle new user registration - migrate guest data
     * This is called when a new WordPress user is created
     */
    public function on_user_register($user_id) {
        $this->trigger_guest_migration($user_id);
    }

    /**
     * ✅ CRITICAL: Handle WooCommerce customer creation - migrate guest data
     * This is called when a new WooCommerce customer is created
     */
    public function on_woocommerce_customer_created($customer_id, $new_customer_data, $password_generated) {
        $this->trigger_guest_migration($customer_id);
    }

    /**
     * ✅ CRITICAL: Trigger guest data migration to user account
     * Migrates all guest sessions, chats, and profiles to the logged-in user
     */
    private function trigger_guest_migration($user_id) {
        // Get guest ID from cookie
        $guest_id = isset($_COOKIE['convertybot_guest_id']) ? sanitize_text_field($_COOKIE['convertybot_guest_id']) : null;

        if (!$guest_id) {
            // No guest ID cookie, nothing to migrate
            return;
        }

        // Check if this specific guest was already migrated to prevent duplicate migrations
        $already_migrated = get_user_meta($user_id, '_convertybot_guest_migrated', true);
        if ($already_migrated === $guest_id) {
            return;
        }

        // Get user data
        $user = get_userdata($user_id);
        if (!$user) {
            return;
        }

        // Use transient to prevent race conditions from multiple hooks firing
        $lock_key = 'convertybot_migration_lock_' . $user_id;
        if (get_transient($lock_key)) {
            return;
        }
        set_transient($lock_key, true, 30); // Lock for 30 seconds

        try {
            // Perform local WordPress database migration
            $this->migrate_guest_data_internal($guest_id, $user_id, $user);

            // Trigger backend API migration (for MongoDB data)
            $this->trigger_backend_migration($guest_id, $user_id, $user);

            // Mark migration as done by setting a user meta flag
            update_user_meta($user_id, '_convertybot_guest_migrated', $guest_id);
            update_user_meta($user_id, '_convertybot_migration_date', current_time('mysql'));
        } finally {
            // Release lock
            delete_transient($lock_key);
        }
    }

    /**
     * Internal migration of WordPress database tables
     */
    private function migrate_guest_data_internal($guest_id, $user_id, $user) {
        global $wpdb;

        $profiles_table = $wpdb->prefix . 'convertybot_user_profiles';
        $sessions_table = $wpdb->prefix . 'convertybot_session_summaries';
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';

        $user_identifier = 'user_' . $user_id;

        // ✅ FIX: More specific query - only find profiles that match THIS guest_id
        // Search for: exact match, guest_XXXXX format, or contains the guest_id
        $guest_profiles = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $profiles_table WHERE
                    user_identifier = %s
                    OR user_identifier = %s
                    OR user_identifier LIKE %s",
                $guest_id,
                'guest_' . $guest_id,
                '%' . $wpdb->esc_like($guest_id) . '%'
            ),
            ARRAY_A
        );

        // ✅ FIX: Filter to only include actual guest profiles (not already migrated ones)
        $guest_profiles = array_filter($guest_profiles, function($profile) {
            // Exclude already migrated profiles
            if (strpos($profile['user_identifier'], '_migrated_') !== false) {
                return false;
            }
            // Exclude user profiles
            if (strpos($profile['user_identifier'], 'user_') === 0 && strpos($profile['user_identifier'], '_migrated_') === false) {
                return false;
            }
            return true;
        });

        if (empty($guest_profiles)) {
            return;
        }

        // Step 2: Get or create user profile
        $user_profile = $this->get_or_create_profile($user_identifier);

        // Step 3: Merge guest data into user profile
        foreach ($guest_profiles as $guest_profile) {
            $this->merge_profile_data($user_profile, $guest_profile);

            // Update sessions to point to user
            $wpdb->update(
                $sessions_table,
                array('user_identifier' => $user_identifier),
                array('user_identifier' => $guest_profile['user_identifier'])
            );

            // Mark guest profile as migrated (don't delete for audit trail)
            $wpdb->update(
                $profiles_table,
                array(
                    'user_identifier' => $guest_profile['user_identifier'] . '_migrated_to_' . $user_identifier,
                    'user_id' => $user_id
                ),
                array('id' => $guest_profile['id'])
            );
        }

        // Step 4: Save merged profile
        $this->save_merged_profile($user_identifier, $user_profile);

        // Step 5: Update user profile with user details
        $wpdb->update(
            $profiles_table,
            array(
                'user_id' => $user_id,
                'user_email' => $user->user_email,
                'first_name' => $user->first_name,
                'last_name' => $user->last_name
            ),
            array('user_identifier' => $user_identifier)
        );
    }

    /**
     * Trigger backend API migration for MongoDB data
     */
    private function trigger_backend_migration($guest_id, $user_id, $user) {
        $options = get_option('convertybot_options', array());

        $plugin_instance = convertybot();
        $api_url = '';
        if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
            $api_url = $plugin_instance->get_api_url();
        }

        if (empty($api_url) || empty($options['api_key'])) {
            return;
        }

        // Decrypt the API key before using it (stored encrypted in database)
        $api_key = $options['api_key'];
        if ($plugin_instance && method_exists($plugin_instance, 'decrypt_api_key')) {
            $api_key = $plugin_instance->decrypt_api_key($api_key);
        }

        // Call backend migration API
        // ✅ FIX: Include user_login for proper username display
        $response = wp_remote_post($api_url . '/user-profile/migrate-guest', array(
            'headers' => array(
                'X-API-Key' => $api_key,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode(array(
                'guestId' => $guest_id,
                'newUserIdentifier' => 'user_' . $user_id,
                'wpProfileData' => array(
                    'user_id' => $user_id,
                    'ID' => $user_id,  // ✅ FIX: Also send as ID for consistency
                    'user_email' => $user->user_email,
                    'first_name' => $user->first_name,
                    'last_name' => $user->last_name,
                    'display_name' => $user->display_name,
                    'user_login' => $user->user_login  // ✅ FIX: Add username
                )
            )),
            'timeout' => 30,
            'sslverify' => false  // ✅ FIX: Bypass SSL for self-signed certs
        ));

    }
    
    /**
     * Get or create user profile
     */
    public function get_or_create_profile($user_identifier) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_user_profiles';
        
        // Try to get existing profile
        $profile = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE user_identifier = %s",
                $user_identifier
            ),
            ARRAY_A
        );
        
        if (!$profile) {
            // Create new profile
            $profile = $this->create_new_profile($user_identifier);
        } else {
            // Update last visit
            $wpdb->update(
                $table,
                array('last_visit' => current_time('mysql')),
                array('user_identifier' => $user_identifier)
            );
            
            // Decode JSON fields
            $profile['preferences'] = json_decode($profile['preferences'], true) ?: array();
            $profile['purchase_history'] = json_decode($profile['purchase_history'], true) ?: array();
            $profile['behavior_profile'] = json_decode($profile['behavior_profile'], true) ?: array();
            $profile['interests'] = json_decode($profile['interests'], true) ?: array();
            $profile['conversation_summary'] = json_decode($profile['conversation_summary'], true) ?: array();
        }
        
        return $profile;
    }
    
    /**
     * Create new user profile
     */
    private function create_new_profile($user_identifier) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_user_profiles';
        
        // Get user data if logged in
        $user_id = 0;
        $user_email = '';
        $first_name = '';
        $last_name = '';
        
        if (is_user_logged_in()) {
            $current_user = wp_get_current_user();
            $user_id = $current_user->ID;
            $user_email = $current_user->user_email;
            $first_name = $current_user->first_name;
            $last_name = $current_user->last_name;
        }
        
        $profile_data = array(
            'user_id' => $user_id ?: null,
            'user_email' => $user_email,
            'user_identifier' => $user_identifier,
            'first_name' => $first_name,
            'last_name' => $last_name,
            'preferred_language' => substr(get_locale(), 0, 2),
            'preferences' => json_encode(array(
                'categories' => array(),
                'priceRange' => array('min' => 0, 'max' => 10000),
                'brands' => array(),
                'features' => array()
            )),
            'purchase_history' => json_encode(array()),
            'behavior_profile' => json_encode(array(
                'avgSessionDuration' => 0,
                'messagesPerSession' => 0,
                'conversionRate' => 0,
                'preferredLanguage' => substr(get_locale(), 0, 2),
                'timeZone' => wp_timezone_string(),
                'visitFrequency' => 'occasional'
            )),
            'interests' => json_encode(array()),
            'conversation_summary' => json_encode(array(
                'totalConversations' => 0,
                'commonTopics' => array(),
                'commonIntents' => array(),
                'lastTopics' => array()
            )),
            'total_sessions' => 0,
            'total_purchases' => 0,
            'total_spent' => 0,
            'last_visit' => current_time('mysql'),
            'first_visit' => current_time('mysql')
        );
        
        $wpdb->insert($table, $profile_data);
        
        // Return decoded version
        $profile_data['preferences'] = json_decode($profile_data['preferences'], true);
        $profile_data['purchase_history'] = json_decode($profile_data['purchase_history'], true);
        $profile_data['behavior_profile'] = json_decode($profile_data['behavior_profile'], true);
        $profile_data['interests'] = json_decode($profile_data['interests'], true);
        $profile_data['conversation_summary'] = json_decode($profile_data['conversation_summary'], true);
        
        return $profile_data;
    }
    
    /**
     * Track purchase intent on thank you page
     * Hooked to woocommerce_thankyou
     */
    public function track_purchase_intent($order_id) {
        // This is just for tracking intent - actual purchase tracking happens in track_purchase
        // No action needed here, kept for hook compatibility
    }

    /**
     * Track WooCommerce purchase
     */
    public function track_purchase($order_id) {
        try {
            global $wpdb;

            $order = wc_get_order($order_id);
            if (!$order) {
                return;
            }

            // Get user identifier
            $user_id = $order->get_user_id();
            $user_email = $order->get_billing_email();
            $user_identifier = $user_id ? 'user_' . $user_id : 'email_' . md5($user_email);

            // Get or create profile
            $profile = $this->get_or_create_profile($user_identifier);

            // Get purchase history
            $purchase_history = $profile['purchase_history'] ?: array();

            // Add order items to purchase history
            foreach ($order->get_items() as $item) {
                $product = $item->get_product();
                if (!$product) continue;

                $purchase_history[] = array(
                    'productId' => $product->get_id(),
                    'productName' => $product->get_name(),
                    'category' => $this->get_product_categories($product->get_id()),
                    'price' => $item->get_total(),
                    'purchaseDate' => $order->get_date_created()->format('Y-m-d H:i:s'),
                    'orderId' => $order_id
                );
            }

            // Update profile
            $table = $wpdb->prefix . 'convertybot_user_profiles';
            $wpdb->update(
                $table,
                array(
                    'purchase_history' => json_encode($purchase_history),
                    'total_purchases' => $wpdb->get_var($wpdb->prepare(
                        "SELECT total_purchases FROM $table WHERE user_identifier = %s",
                        $user_identifier
                    )) + 1,
                    'total_spent' => $wpdb->get_var($wpdb->prepare(
                        "SELECT total_spent FROM $table WHERE user_identifier = %s",
                        $user_identifier
                    )) + $order->get_total()
                ),
                array('user_identifier' => $user_identifier)
            );

            // Send to backend API
            $this->sync_profile_to_backend($user_identifier);

        } catch (Exception $e) {
            error_log('ConvertyBot user profile tracking error: ' . $e->getMessage());
        } catch (Error $e) {
            error_log('ConvertyBot user profile tracking error: ' . $e->getMessage());
        }
    }
    
    /**
     * Save session summary when chat ends
     */
    public function save_session_summary() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        global $wpdb;

        $session_id = isset($_POST['session_id']) ? sanitize_text_field(wp_unslash($_POST['session_id'])) : '';
        $user_identifier = isset($_POST['user_identifier']) ? sanitize_text_field(wp_unslash($_POST['user_identifier'])) : '';
        
        if (!$user_identifier) {
            // Try to determine user identifier
            if (is_user_logged_in()) {
                $user_identifier = 'user_' . get_current_user_id();
            } else {
                $user_identifier = 'session_' . $session_id;
            }
        }
        
        // Get session data
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
        $messages = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $messages_table WHERE session_id = %s ORDER BY timestamp ASC",
                $session_id
            )
        );
        
        if (empty($messages)) {
            wp_send_json_error(esc_html__('No messages found for session', 'convertybot'));
            return;
        }
        
        // Analyze session
        $topics = array();
        $intents = array();
        $products_viewed = array();
        $sentiment_total = 0;
        $message_count = count($messages);
        
        foreach ($messages as $msg) {
            if ($msg->message_type === 'bot' && $msg->products_data) {
                $products = json_decode($msg->products_data, true);
                if ($products) {
                    foreach ($products as $product) {
                        $products_viewed[] = $product['name'] ?? $product['id'];
                    }
                }
            }
        }
        
        // Save session summary
        $summary_table = $wpdb->prefix . 'convertybot_session_summaries';
        $wpdb->insert(
            $summary_table,
            array(
                'session_id' => $session_id,
                'user_identifier' => $user_identifier,
                'topics' => json_encode($topics),
                'intents' => json_encode($intents),
                'products_viewed' => json_encode(array_unique($products_viewed)),
                'products_interested' => json_encode(array()),
                'sentiment_score' => $sentiment_total / max($message_count, 1),
                'outcome' => 'engaged',
                'message_count' => $message_count,
                'duration_seconds' => 0, // Calculate from timestamps if needed
                'language_used' => substr(get_locale(), 0, 2),
                'session_date' => current_time('mysql')
            )
        );
        
        // Update user profile
        $this->update_profile_from_session($user_identifier, $session_id);
        
        // Sync to backend
        $this->sync_profile_to_backend($user_identifier);
        
        wp_send_json_success(esc_html__('Session summary saved', 'convertybot'));
    }
    
    /**
     * Handle guest data migration when user logs in
     */
    public function migrate_guest_data() {
        if (!isset($_POST['nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['nonce'])), 'convertybot_frontend_nonce')) {
            wp_die(esc_html__('Security check failed.', 'convertybot'));
        }

        global $wpdb;

        $raw_migration_data = isset($_POST['migrationData']) ? sanitize_text_field(wp_unslash($_POST['migrationData'])) : '';
        $migration_data = json_decode($raw_migration_data, true);
        
        if (!$migration_data || !isset($migration_data['guestId']) || !isset($migration_data['userId'])) {
            wp_send_json_error(esc_html__('Invalid migration data provided', 'convertybot'));
            return;
        }
        
        $guest_id = sanitize_text_field($migration_data['guestId']);
        $fingerprint = sanitize_text_field($migration_data['fingerprint']);
        $user_id = intval($migration_data['userId']);
        
        try {
            // Step 1: Find all profiles associated with this guest
            $profiles_table = $wpdb->prefix . 'convertybot_user_profiles';
            $sessions_table = $wpdb->prefix . 'convertybot_session_summaries';
            $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
            
            // Find guest profiles by guest_id or fingerprint
            $guest_profiles = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT * FROM $profiles_table WHERE user_identifier LIKE %s OR user_identifier LIKE %s",
                    'guest_' . $guest_id . '%',
                    'guest_%' . $fingerprint . '%'
                ),
                ARRAY_A
            );
            
            // Get or create user profile
            $user_identifier = 'user_' . $user_id;
            $user_profile = $this->get_or_create_profile($user_identifier);
            
            // Step 2: Merge all guest data into user profile
            foreach ($guest_profiles as $guest_profile) {
                $this->merge_profile_data($user_profile, $guest_profile);
                
                // Update sessions to point to user
                $wpdb->update(
                    $sessions_table,
                    array('user_identifier' => $user_identifier),
                    array('user_identifier' => $guest_profile['user_identifier'])
                );
                
                // Update messages to point to user (by session_id)
                $guest_sessions = $wpdb->get_results(
                    $wpdb->prepare(
                        "SELECT session_id FROM $sessions_table WHERE user_identifier = %s",
                        $guest_profile['user_identifier']
                    )
                );
                
                foreach ($guest_sessions as $session) {
                    // Messages are linked by session_id, so they'll automatically be linked
                }
                
                // Mark guest profile as migrated (don't delete, keep for audit)
                $wpdb->update(
                    $profiles_table,
                    array(
                        'user_identifier' => $user_identifier . '_migrated_' . time(),
                        'user_id' => $user_id
                    ),
                    array('id' => $guest_profile['id'])
                );
            }
            
            // Step 3: Update the merged user profile in database
            $this->save_merged_profile($user_identifier, $user_profile);

            // Step 4: Sync to backend profile
            $this->sync_profile_to_backend($user_identifier);

            // ✅ Step 5: Trigger FULL backend migration (MongoDB: chatsessions, engagement sessions)
            $user = get_userdata($user_id);
            if ($user) {
                $this->trigger_backend_migration($guest_id, $user_id, $user);
            }

            wp_send_json_success(array(
                'message' => 'Guest data migration completed successfully',
                'profiles_migrated' => count($guest_profiles),
                'user_identifier' => $user_identifier
            ));
            
        } catch (Exception $e) {
            wp_send_json_error(esc_html__('Migration failed.', 'convertybot'));
        }
    }
    
    /**
     * Merge guest profile data into user profile
     */
    private function merge_profile_data(&$user_profile, $guest_profile) {
        // Merge interests
        $guest_interests = json_decode($guest_profile['interests'], true) ?: array();
        $user_profile['interests'] = array_unique(array_merge($user_profile['interests'], $guest_interests));
        
        // Merge preferences
        $guest_preferences = json_decode($guest_profile['preferences'], true) ?: array();
        if ($guest_preferences) {
            // Merge categories
            if (isset($guest_preferences['categories'])) {
                $user_profile['preferences']['categories'] = array_unique(
                    array_merge($user_profile['preferences']['categories'], $guest_preferences['categories'])
                );
            }
            
            // Merge brands
            if (isset($guest_preferences['brands'])) {
                $user_profile['preferences']['brands'] = array_unique(
                    array_merge($user_profile['preferences']['brands'] ?: array(), $guest_preferences['brands'])
                );
            }
            
            // Merge features
            if (isset($guest_preferences['features'])) {
                $user_profile['preferences']['features'] = array_unique(
                    array_merge($user_profile['preferences']['features'], $guest_preferences['features'])
                );
            }
            
            // Update price range to more permissive range
            if (isset($guest_preferences['priceRange'])) {
                $user_profile['preferences']['priceRange']['min'] = min(
                    $user_profile['preferences']['priceRange']['min'],
                    $guest_preferences['priceRange']['min']
                );
                $user_profile['preferences']['priceRange']['max'] = max(
                    $user_profile['preferences']['priceRange']['max'],
                    $guest_preferences['priceRange']['max']
                );
            }
        }
        
        // Merge purchase history
        $guest_purchases = json_decode($guest_profile['purchase_history'], true) ?: array();
        $user_profile['purchase_history'] = array_merge($user_profile['purchase_history'], $guest_purchases);
        
        // Update totals
        $user_profile['total_sessions'] += $guest_profile['total_sessions'];
        $user_profile['total_purchases'] += $guest_profile['total_purchases'];
        $user_profile['total_spent'] += $guest_profile['total_spent'];
        
        // Update conversation summary
        $guest_conversation = json_decode($guest_profile['conversation_summary'], true) ?: array();
        if ($guest_conversation) {
            $user_profile['conversation_summary']['totalConversations'] += $guest_conversation['totalConversations'] ?: 0;
            
            // Merge common topics
            if (isset($guest_conversation['commonTopics'])) {
                $user_profile['conversation_summary']['commonTopics'] = array_unique(
                    array_merge($user_profile['conversation_summary']['commonTopics'], $guest_conversation['commonTopics'])
                );
            }
            
            // Use most recent topics
            if (isset($guest_conversation['lastTopics'])) {
                $user_profile['conversation_summary']['lastTopics'] = $guest_conversation['lastTopics'];
            }
        }
    }
    
    /**
     * Save merged profile to database
     */
    private function save_merged_profile($user_identifier, $profile_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_user_profiles';
        
        $wpdb->update(
            $table,
            array(
                'preferences' => json_encode($profile_data['preferences']),
                'purchase_history' => json_encode($profile_data['purchase_history']),
                'interests' => json_encode($profile_data['interests']),
                'conversation_summary' => json_encode($profile_data['conversation_summary']),
                'total_sessions' => $profile_data['total_sessions'],
                'total_purchases' => $profile_data['total_purchases'],
                'total_spent' => $profile_data['total_spent'],
                'last_visit' => current_time('mysql')
            ),
            array('user_identifier' => $user_identifier)
        );
    }
    
    /**
     * Update profile from session
     */
    private function update_profile_from_session($user_identifier, $session_id) {
        global $wpdb;
        
        $profile = $this->get_or_create_profile($user_identifier);
        
        // Increment session count
        $table = $wpdb->prefix . 'convertybot_user_profiles';
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE $table SET total_sessions = total_sessions + 1 WHERE user_identifier = %s",
                $user_identifier
            )
        );
    }
    
    /**
     * Sync profile to backend API
     */
    private function sync_profile_to_backend($user_identifier) {
        $profile = $this->get_or_create_profile($user_identifier);
        $options = get_option('convertybot_options', array());

        $plugin_instance = convertybot();
        $api_url = '';
        if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
            $api_url = $plugin_instance->get_api_url();
        }

        if (empty($api_url) || empty($options['api_key'])) {
            return;
        }

        // ✅ CRITICAL FIX: Decrypt the API key before using it!
        $api_key = $options['api_key'];
        if ($plugin_instance && method_exists($plugin_instance, 'decrypt_api_key')) {
            $api_key = $plugin_instance->decrypt_api_key($api_key);
        }

        // Send profile to backend
        wp_remote_post($api_url . '/user-profile/sync', array(
            'headers' => array(
                'X-API-Key' => $api_key,
                'Content-Type' => 'application/json'
            ),
            'body' => json_encode(array(
                'userIdentifier' => $user_identifier,
                'profile' => $profile
            )),
            'timeout' => 10,
            'blocking' => false // Don't wait for response
        ));
    }
    
    /**
     * Get product categories
     */
    private function get_product_categories($product_id) {
        $terms = get_the_terms($product_id, 'product_cat');
        if ($terms && !is_wp_error($terms)) {
            $categories = array();
            foreach ($terms as $term) {
                $categories[] = $term->name;
            }
            return implode(', ', $categories);
        }
        return '';
    }
    
    /**
     * Get enriched context for frontend
     */
    public function get_enriched_context($user_identifier) {
        $profile = $this->get_or_create_profile($user_identifier);
        
        global $wpdb;
        $summary_table = $wpdb->prefix . 'convertybot_session_summaries';
        
        // Get recent sessions
        $recent_sessions = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $summary_table WHERE user_identifier = %s ORDER BY session_date DESC LIMIT 5",
                $user_identifier
            ),
            ARRAY_A
        );
        
        // Calculate insights
        $days_since_last_visit = 0;
        if ($profile['last_visit']) {
            $last_visit = strtotime($profile['last_visit']);
            $days_since_last_visit = floor((time() - $last_visit) / (60 * 60 * 24));
        }
        
        return array(
            'isReturningCustomer' => $profile['total_sessions'] > 1,
            'daysSinceLastVisit' => $days_since_last_visit,
            'totalPurchases' => $profile['total_purchases'],
            'totalSpent' => $profile['total_spent'],
            'preferences' => $profile['preferences'],
            'interests' => $profile['interests'],
            'recentSessions' => $recent_sessions,
            'vipStatus' => $this->calculate_vip_status($profile['total_spent'])
        );
    }
    
    /**
     * Calculate VIP status based on spending
     */
    private function calculate_vip_status($total_spent) {
        if ($total_spent > 10000) return 'platinum';
        if ($total_spent > 5000) return 'gold';
        if ($total_spent > 1000) return 'silver';
        return 'regular';
    }
}

// Initialize
ConvertyBot_User_Profile::get_instance();