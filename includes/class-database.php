<?php
/**
 * Database management class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Database {
    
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
        // Database initialization handled by main plugin
    }
    
    /**
     * Create database tables
     */
    public static function create_tables() {
        global $wpdb;
        
        $charset_collate = $wpdb->get_charset_collate();
        
        // Chat sessions table
        $table_chat_sessions = $wpdb->prefix . 'convertybot_chat_sessions';
        $sql_chat_sessions = "CREATE TABLE $table_chat_sessions (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            user_id bigint(20) DEFAULT NULL,
            user_email varchar(255) DEFAULT NULL,
            user_ip varchar(45) NOT NULL,
            user_agent text DEFAULT NULL,
            started_at datetime DEFAULT CURRENT_TIMESTAMP,
            ended_at datetime DEFAULT NULL,
            total_messages int(11) DEFAULT 0,
            products_shown text DEFAULT NULL,
            products_clicked text DEFAULT NULL,
            coupons_generated text DEFAULT NULL,
            conversion_value decimal(10,2) DEFAULT 0,
            user_rating tinyint(1) DEFAULT NULL,
            user_feedback text DEFAULT NULL,
            status enum('active', 'ended', 'abandoned') DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY session_id (session_id),
            KEY user_id (user_id),
            KEY status (status),
            KEY started_at (started_at)
        ) $charset_collate;";
        
        // Chat messages table
        $table_chat_messages = $wpdb->prefix . 'convertybot_chat_messages';
        $sql_chat_messages = "CREATE TABLE $table_chat_messages (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            message_type enum('user', 'bot', 'system') NOT NULL,
            message_content text NOT NULL,
            message_data longtext DEFAULT NULL,
            products_data longtext DEFAULT NULL,
            timestamp datetime DEFAULT CURRENT_TIMESTAMP,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY message_type (message_type),
            KEY timestamp (timestamp)
        ) $charset_collate;";
        
        // User engagement tracking table
        $table_user_engagement = $wpdb->prefix . 'convertybot_user_engagement';
        $sql_user_engagement = "CREATE TABLE $table_user_engagement (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            product_id bigint(20) NOT NULL,
            time_spent int(11) DEFAULT 0,
            clicks_count int(11) DEFAULT 0,
            scroll_percentage tinyint(3) DEFAULT 0,
            page_views int(11) DEFAULT 0,
            add_to_cart tinyint(1) DEFAULT 0,
            purchase tinyint(1) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY session_id (session_id),
            KEY product_id (product_id),
            KEY created_at (created_at)
        ) $charset_collate;";
        
        // Coupon rules table
        $table_coupon_rules = $wpdb->prefix . 'convertybot_coupon_rules';
        $sql_coupon_rules = "CREATE TABLE $table_coupon_rules (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            rule_name varchar(255) NOT NULL,
            rule_type enum('category', 'product', 'cart_total') NOT NULL,
            target_ids text DEFAULT NULL,
            discount_type enum('percentage', 'fixed') NOT NULL,
            discount_value decimal(10,2) NOT NULL,
            max_discount decimal(10,2) DEFAULT NULL,
            min_cart_amount decimal(10,2) DEFAULT 0,
            usage_limit int(11) DEFAULT 1,
            expiry_hours int(11) DEFAULT 24,
            conditions longtext DEFAULT NULL,
            min_engagement_score int(11) DEFAULT 0,
            min_time_spent int(11) DEFAULT 0,
            min_clicks int(11) DEFAULT 0,
            min_messages int(11) DEFAULT 0,
            is_active tinyint(1) DEFAULT 1,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY rule_type (rule_type),
            KEY is_active (is_active),
            KEY min_engagement_score (min_engagement_score)
        ) $charset_collate;";
        
        // Generated coupons table
        $table_generated_coupons = $wpdb->prefix . 'convertybot_generated_coupons';
        $sql_generated_coupons = "CREATE TABLE $table_generated_coupons (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) DEFAULT NULL,
            user_id varchar(255) DEFAULT NULL,
            coupon_code varchar(255) NOT NULL,
            rule_id bigint(20) DEFAULT 0,
            wc_coupon_id bigint(20) DEFAULT NULL,
            discount_type enum('percentage', 'fixed', 'fixed_cart', 'fixed_product') NOT NULL,
            discount_value decimal(10,2) NOT NULL,
            actual_discount_amount decimal(10,2) DEFAULT NULL,
            min_cart_amount decimal(10,2) DEFAULT 0,
            expiry_date datetime DEFAULT NULL,
            usage_count int(11) DEFAULT 0,
            usage_limit int(11) DEFAULT 1,
            is_used tinyint(1) DEFAULT 0,
            used_at datetime DEFAULT NULL,
            order_id bigint(20) DEFAULT NULL,
            status enum('active', 'applied', 'used', 'expired', 'cancelled') DEFAULT 'active',
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY coupon_code (coupon_code),
            KEY session_id (session_id),
            KEY user_id (user_id),
            KEY rule_id (rule_id),
            KEY status (status),
            KEY expiry_date (expiry_date),
            KEY order_id (order_id)
        ) $charset_collate;";
        
        // Analytics summary table
        $table_analytics = $wpdb->prefix . 'convertybot_analytics';
        $sql_analytics = "CREATE TABLE $table_analytics (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            date_recorded date NOT NULL,
            total_sessions int(11) DEFAULT 0,
            active_sessions int(11) DEFAULT 0,
            completed_sessions int(11) DEFAULT 0,
            abandoned_sessions int(11) DEFAULT 0,
            total_messages int(11) DEFAULT 0,
            products_shown int(11) DEFAULT 0,
            products_clicked int(11) DEFAULT 0,
            coupons_generated int(11) DEFAULT 0,
            coupons_used int(11) DEFAULT 0,
            total_conversions int(11) DEFAULT 0,
            conversion_value decimal(15,2) DEFAULT 0,
            avg_session_duration int(11) DEFAULT 0,
            avg_messages_per_session decimal(5,2) DEFAULT 0,
            avg_rating decimal(3,2) DEFAULT 0,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY date_recorded (date_recorded)
        ) $charset_collate;";
        
        // User profiles table - stores long-term customer data
        $table_user_profiles = $wpdb->prefix . 'convertybot_user_profiles';
        $sql_user_profiles = "CREATE TABLE $table_user_profiles (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            user_id bigint(20) DEFAULT NULL,
            user_email varchar(255) DEFAULT NULL,
            user_identifier varchar(255) NOT NULL,
            first_name varchar(100) DEFAULT NULL,
            last_name varchar(100) DEFAULT NULL,
            preferred_language varchar(10) DEFAULT 'en',
            preferences longtext DEFAULT NULL,
            purchase_history longtext DEFAULT NULL,
            behavior_profile longtext DEFAULT NULL,
            interests longtext DEFAULT NULL,
            conversation_summary longtext DEFAULT NULL,
            total_sessions int(11) DEFAULT 0,
            total_purchases int(11) DEFAULT 0,
            total_spent decimal(15,2) DEFAULT 0,
            last_visit datetime DEFAULT NULL,
            first_visit datetime DEFAULT CURRENT_TIMESTAMP,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            updated_at datetime DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY user_identifier (user_identifier),
            KEY user_id (user_id),
            KEY user_email (user_email),
            KEY last_visit (last_visit)
        ) $charset_collate;";
        
        // Session summaries table - stores conversation outcomes
        $table_session_summaries = $wpdb->prefix . 'convertybot_session_summaries';
        $sql_session_summaries = "CREATE TABLE $table_session_summaries (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            session_id varchar(255) NOT NULL,
            user_identifier varchar(255) NOT NULL,
            topics longtext DEFAULT NULL,
            intents longtext DEFAULT NULL,
            products_viewed longtext DEFAULT NULL,
            products_interested longtext DEFAULT NULL,
            sentiment_score decimal(3,2) DEFAULT 0,
            outcome enum('purchased', 'abandoned', 'researching', 'engaged') DEFAULT 'engaged',
            conversion_value decimal(10,2) DEFAULT 0,
            message_count int(11) DEFAULT 0,
            duration_seconds int(11) DEFAULT 0,
            language_used varchar(10) DEFAULT NULL,
            session_date datetime DEFAULT CURRENT_TIMESTAMP,
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY session_id (session_id),
            KEY user_identifier (user_identifier),
            KEY session_date (session_date),
            KEY outcome (outcome)
        ) $charset_collate;";
        
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        
        dbDelta($sql_chat_sessions);
        dbDelta($sql_chat_messages);
        dbDelta($sql_user_engagement);
        dbDelta($sql_coupon_rules);
        dbDelta($sql_generated_coupons);
        dbDelta($sql_analytics);
        dbDelta($sql_user_profiles);
        dbDelta($sql_session_summaries);

        // ✅ FIX: Migrate existing tables to add new columns for coupon usage tracking
        self::migrate_coupon_tracking_columns();

        // Create default coupon rules
        self::create_default_coupon_rules();
    }

    /**
     * Migrate existing coupon tracking table to add new columns
     */
    private static function migrate_coupon_tracking_columns() {
        global $wpdb;
        $table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Check if table exists
        $table_exists = $wpdb->get_var("SHOW TABLES LIKE '$table'") === $table;
        if (!$table_exists) {
            return; // Table will be created by dbDelta
        }

        // Add user_id column if doesn't exist
        $column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table LIKE 'user_id'");
        if (empty($column_exists)) {
            $wpdb->query("ALTER TABLE $table ADD COLUMN user_id varchar(255) DEFAULT NULL AFTER session_id");
            $wpdb->query("ALTER TABLE $table ADD INDEX user_id (user_id)");
        }

        // Add actual_discount_amount column if doesn't exist
        $column_exists = $wpdb->get_results("SHOW COLUMNS FROM $table LIKE 'actual_discount_amount'");
        if (empty($column_exists)) {
            $wpdb->query("ALTER TABLE $table ADD COLUMN actual_discount_amount decimal(10,2) DEFAULT NULL AFTER discount_value");
        }

        // Update status enum to include 'applied'
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN status enum('active', 'applied', 'used', 'expired', 'cancelled') DEFAULT 'active'");

        // Update discount_type enum to include WooCommerce types
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN discount_type enum('percentage', 'fixed', 'fixed_cart', 'fixed_product') NOT NULL");

        // Make session_id and rule_id nullable for backend-generated coupons
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN session_id varchar(255) DEFAULT NULL");
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN rule_id bigint(20) DEFAULT 0");
        $wpdb->query("ALTER TABLE $table MODIFY COLUMN expiry_date datetime DEFAULT NULL");
    }
    
    /**
     * Drop database tables
     */
    public static function drop_tables() {
        global $wpdb;
        
        $tables = array(
            $wpdb->prefix . 'convertybot_chat_sessions',
            $wpdb->prefix . 'convertybot_chat_messages',
            $wpdb->prefix . 'convertybot_user_engagement',
            $wpdb->prefix . 'convertybot_coupon_rules',
            $wpdb->prefix . 'convertybot_generated_coupons',
            $wpdb->prefix . 'convertybot_analytics'
        );
        
        foreach ($tables as $table) {
            $wpdb->query("DROP TABLE IF EXISTS $table");
        }
    }
    
    /**
     * Create default coupon rules
     */
    private static function create_default_coupon_rules() {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_coupon_rules';
        
        // Check if rules already exist
        $existing = $wpdb->get_var("SELECT COUNT(*) FROM $table");
        if ($existing > 0) {
            return;
        }
        
        // Default rules
        $default_rules = array(
            array(
                'rule_name' => 'General Cart Discount',
                'rule_type' => 'cart_total',
                'target_ids' => null,
                'discount_type' => 'percentage',
                'discount_value' => 10.00,
                'max_discount' => 50.00,
                'min_cart_amount' => 50.00,
                'usage_limit' => 1,
                'expiry_hours' => 24,
                'conditions' => json_encode(array('min_engagement_score' => 70)),
                'is_active' => 1
            ),
            array(
                'rule_name' => 'High Interest Product Discount',
                'rule_type' => 'product',
                'target_ids' => null, // Will be set dynamically
                'discount_type' => 'percentage',
                'discount_value' => 15.00,
                'max_discount' => 100.00,
                'min_cart_amount' => 0.00,
                'usage_limit' => 1,
                'expiry_hours' => 48,
                'conditions' => json_encode(array('min_time_spent' => 60, 'min_clicks' => 3)),
                'is_active' => 1
            )
        );
        
        foreach ($default_rules as $rule) {
            $wpdb->insert($table, $rule);
        }
    }
    
    /**
     * Get chat session
     */
    public function get_chat_session($session_id) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        return $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE session_id = %s",
                $session_id
            )
        );
    }
    
    /**
     * Create chat session
     */
    public function create_chat_session($session_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        $defaults = array(
            'session_id' => wp_generate_uuid4(),
            'user_id' => get_current_user_id() ?: null,
            'user_email' => null,
            'user_ip' => isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '',
            'user_agent' => isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '',
            'status' => 'active'
        );
        
        $data = wp_parse_args($session_data, $defaults);
        
        $result = $wpdb->insert($table, $data);
        
        if ($result) {
            return $data['session_id'];
        }
        
        return false;
    }
    
    /**
     * Add chat message
     */
    public function add_chat_message($session_id, $message_type, $message_content, $message_data = null, $products_data = null) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_chat_messages';
        
        $data = array(
            'session_id' => $session_id,
            'message_type' => $message_type,
            'message_content' => $message_content,
            'message_data' => $message_data ? json_encode($message_data) : null,
            'products_data' => $products_data ? json_encode($products_data) : null
        );
        
        return $wpdb->insert($table, $data);
    }
    
    /**
     * Get chat messages for a session
     */
    public function get_chat_messages($session_id, $limit = 10) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_chat_messages';
        
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE session_id = %s ORDER BY timestamp DESC LIMIT %d",
                $session_id,
                $limit
            )
        );
    }
    
    /**
     * Update user engagement
     */
    public function update_user_engagement($session_id, $product_id, $engagement_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_user_engagement';
        
        // Check if record exists
        $existing = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $table WHERE session_id = %s AND product_id = %d",
                $session_id,
                $product_id
            )
        );
        
        if ($existing) {
            // Update existing record
            $update_data = array();
            
            if (isset($engagement_data['time_spent'])) {
                $update_data['time_spent'] = max($existing->time_spent, $engagement_data['time_spent']);
            }
            
            if (isset($engagement_data['clicks_count'])) {
                $update_data['clicks_count'] = $existing->clicks_count + $engagement_data['clicks_count'];
            }
            
            if (isset($engagement_data['scroll_percentage'])) {
                $update_data['scroll_percentage'] = max($existing->scroll_percentage, $engagement_data['scroll_percentage']);
            }
            
            if (isset($engagement_data['page_views'])) {
                $update_data['page_views'] = $existing->page_views + 1;
            }
            
            if (isset($engagement_data['add_to_cart'])) {
                $update_data['add_to_cart'] = 1;
            }
            
            if (isset($engagement_data['purchase'])) {
                $update_data['purchase'] = 1;
            }
            
            if (!empty($update_data)) {
                return $wpdb->update(
                    $table,
                    $update_data,
                    array(
                        'session_id' => $session_id,
                        'product_id' => $product_id
                    )
                );
            }
        } else {
            // Create new record
            $data = array_merge(
                array(
                    'session_id' => $session_id,
                    'product_id' => $product_id,
                    'time_spent' => 0,
                    'clicks_count' => 0,
                    'scroll_percentage' => 0,
                    'page_views' => 1
                ),
                $engagement_data
            );
            
            return $wpdb->insert($table, $data);
        }
        
        return false;
    }
    
    /**
     * Generate coupon code
     */
    public function generate_coupon($session_id, $rule_id, $coupon_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_generated_coupons';
        
        // Generate unique coupon code
        $coupon_code = 'AI' . strtoupper(wp_generate_password(8, false));
        
        // Check if code exists
        while ($wpdb->get_var($wpdb->prepare("SELECT id FROM $table WHERE coupon_code = %s", $coupon_code))) {
            $coupon_code = 'AI' . strtoupper(wp_generate_password(8, false));
        }
        
        $data = array_merge(
            array(
                'session_id' => $session_id,
                'coupon_code' => $coupon_code,
                'rule_id' => $rule_id,
                'expiry_date' => gmdate('Y-m-d H:i:s', strtotime('+24 hours')),
                'usage_limit' => 1
            ),
            $coupon_data
        );
        
        $result = $wpdb->insert($table, $data);
        
        if ($result) {
            return $coupon_code;
        }
        
        return false;
    }
}