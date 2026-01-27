<?php
/**
 * Coupon Manager class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Coupon_Manager {
    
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
        // Hook into WooCommerce coupon validation
        add_filter('woocommerce_coupon_is_valid', array($this, 'validate_ai_coupon'), 10, 2);

        // Track coupon application (when added to cart)
        add_action('woocommerce_applied_coupon', array($this, 'track_coupon_application'));

        // Track actual coupon USAGE when order is placed/completed
        // Multiple hooks to catch all scenarios:
        // 1. woocommerce_checkout_order_processed - fires immediately when checkout is processed
        // 2. woocommerce_order_status_processing - fires when order goes to "Processing" (most common)
        // 3. woocommerce_order_status_completed - fires when order is marked "Completed"
        // 4. woocommerce_payment_complete - fires when payment is completed
        add_action('woocommerce_checkout_order_processed', array($this, 'track_coupon_order_usage'), 10, 3);
        add_action('woocommerce_order_status_processing', array($this, 'track_coupon_order_completion'), 10, 1);
        add_action('woocommerce_order_status_completed', array($this, 'track_coupon_order_completion'), 10, 1);
        add_action('woocommerce_payment_complete', array($this, 'track_coupon_order_completion'), 10, 1);

        // Clean up expired coupons
        add_action('convertybot_cleanup_coupons', array($this, 'cleanup_expired_coupons'));

        if (!wp_next_scheduled('convertybot_cleanup_coupons')) {
            wp_schedule_event(time(), 'daily', 'convertybot_cleanup_coupons');
        }
    }
    
    /**
     * Generate dynamic coupon
     */
    public function generate_coupon($session_id, $rule_id, $coupon_data = array()) {
        global $wpdb;
        
        $rules_table = $wpdb->prefix . 'convertybot_coupon_rules';
        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
        
        // Get coupon rule
        $rule = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $rules_table WHERE id = %d AND is_active = 1",
                $rule_id
            )
        );
        
        if (!$rule) {
            return false;
        }
        
        // Check if user qualifies for this coupon
        if (!$this->check_coupon_eligibility($session_id, $rule)) {
            return false;
        }
        
        // Generate unique coupon code
        $coupon_code = 'AI' . strtoupper(wp_generate_password(8, false));
        
        // Ensure uniqueness
        while ($this->coupon_exists($coupon_code)) {
            $coupon_code = 'AI' . strtoupper(wp_generate_password(8, false));
        }
        
        // Calculate expiry date
        $expiry_date = gmdate('Y-m-d H:i:s', strtotime('+' . $rule->expiry_hours . ' hours'));
        
        // Create WooCommerce coupon
        $wc_coupon_id = $this->create_woocommerce_coupon($coupon_code, $rule, $coupon_data);
        
        if (!$wc_coupon_id) {
            return false;
        }
        
        // Save coupon to database
        $result = $wpdb->insert(
            $coupons_table,
            array(
                'session_id' => $session_id,
                'coupon_code' => $coupon_code,
                'rule_id' => $rule_id,
                'wc_coupon_id' => $wc_coupon_id,
                'discount_type' => $rule->discount_type,
                'discount_value' => $rule->discount_value,
                'min_cart_amount' => $rule->min_cart_amount,
                'expiry_date' => $expiry_date,
                'usage_limit' => $rule->usage_limit,
                'status' => 'active'
            )
        );
        
        if ($result) {
            return $coupon_code;
        }
        
        return false;
    }
    
    /**
     * Check if user is eligible for coupon
     */
    private function check_coupon_eligibility($session_id, $rule) {
        if (!$rule->conditions) {
            return true;
        }
        
        $conditions = json_decode($rule->conditions, true);
        if (!is_array($conditions)) {
            return true;
        }
        
        global $wpdb;
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        // Check minimum engagement score
        if (isset($conditions['min_engagement_score'])) {
            $engagement_score = $this->calculate_engagement_score($session_id);
            if ($engagement_score < $conditions['min_engagement_score']) {
                return false;
            }
        }
        
        // Check minimum time spent
        if (isset($conditions['min_time_spent'])) {
            $total_time = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT SUM(time_spent) FROM $engagement_table WHERE session_id = %s",
                    $session_id
                )
            );
            
            if ($total_time < $conditions['min_time_spent']) {
                return false;
            }
        }
        
        // Check minimum clicks
        if (isset($conditions['min_clicks'])) {
            $total_clicks = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT SUM(clicks_count) FROM $engagement_table WHERE session_id = %s",
                    $session_id
                )
            );
            
            if ($total_clicks < $conditions['min_clicks']) {
                return false;
            }
        }
        
        // Check minimum messages
        if (isset($conditions['min_messages'])) {
            $session = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT total_messages FROM $sessions_table WHERE session_id = %s",
                    $session_id
                )
            );
            
            if (!$session || $session->total_messages < $conditions['min_messages']) {
                return false;
            }
        }
        
        return true;
    }
    
    /**
     * Calculate engagement score
     */
    private function calculate_engagement_score($session_id) {
        global $wpdb;
        
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        $engagement_data = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    AVG(time_spent) as avg_time,
                    AVG(clicks_count) as avg_clicks,
                    AVG(scroll_percentage) as avg_scroll,
                    COUNT(*) as products_viewed
                 FROM $engagement_table 
                 WHERE session_id = %s",
                $session_id
            )
        );
        
        $session_data = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT total_messages FROM $sessions_table WHERE session_id = %s",
                $session_id
            )
        );
        
        if (!$engagement_data || !$session_data) {
            return 0;
        }
        
        // Calculate score based on various factors
        $score = 0;
        
        // Time spent (0-30 points)
        $score += min(30, ($engagement_data->avg_time / 10));
        
        // Clicks (0-20 points)
        $score += min(20, ($engagement_data->avg_clicks * 5));
        
        // Scroll depth (0-20 points)
        $score += min(20, ($engagement_data->avg_scroll / 5));
        
        // Products viewed (0-15 points)
        $score += min(15, ($engagement_data->products_viewed * 3));
        
        // Messages (0-15 points)
        $score += min(15, ($session_data->total_messages * 2));
        
        return round($score);
    }
    
    /**
     * Create WooCommerce coupon
     */
    private function create_woocommerce_coupon($coupon_code, $rule, $coupon_data) {
        $coupon = new WC_Coupon();

        $coupon->set_code($coupon_code);
        $coupon->set_description('AI Generated Coupon');

        // ✅ FIX: Map discount_type to WooCommerce format
        // WordPress uses: 'percentage', 'fixed'
        // WooCommerce expects: 'percent', 'fixed_cart', 'fixed_product'
        $wc_discount_type = 'percent';
        if ($rule->discount_type === 'percentage') {
            $wc_discount_type = 'percent';
        } elseif ($rule->discount_type === 'fixed') {
            // For fixed discounts, use rule_type to determine cart vs product
            $wc_discount_type = ($rule->rule_type === 'product') ? 'fixed_product' : 'fixed_cart';
        }
        $coupon->set_discount_type($wc_discount_type);
        $coupon->set_amount($rule->discount_value);
        $coupon->set_individual_use(true);
        $coupon->set_usage_limit($rule->usage_limit);
        $coupon->set_usage_limit_per_user(1);
        $coupon->set_minimum_amount($rule->min_cart_amount);

        // NOTE: max_discount is for AI decision-making (cap on percentage discount value)
        // Do NOT set as WooCommerce maximum_amount (which means "maximum cart spend")
        // The AI calculates the correct percentage based on this cap

        // Set expiry date
        $expiry_date = new DateTime();
        $expiry_date->add(new DateInterval('PT' . $rule->expiry_hours . 'H'));
        $coupon->set_date_expires($expiry_date);
        
        // Set product/category restrictions
        if ($rule->rule_type === 'product' && $rule->target_ids) {
            $product_ids = array_map('intval', explode(',', $rule->target_ids));
            $coupon->set_product_ids($product_ids);
        } elseif ($rule->rule_type === 'category' && $rule->target_ids) {
            $category_ids = array_map('intval', explode(',', $rule->target_ids));
            $coupon->set_product_categories($category_ids);
        }
        
        // Additional restrictions from coupon_data
        if (isset($coupon_data['exclude_products'])) {
            $coupon->set_excluded_product_ids($coupon_data['exclude_products']);
        }
        
        if (isset($coupon_data['exclude_categories'])) {
            $coupon->set_excluded_product_categories($coupon_data['exclude_categories']);
        }
        
        $coupon_id = $coupon->save();
        
        return $coupon_id;
    }
    
    /**
     * Check if coupon exists
     */
    private function coupon_exists($coupon_code) {
        global $wpdb;
        
        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
        
        $exists = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM $coupons_table WHERE coupon_code = %s",
                $coupon_code
            )
        );
        
        return (bool) $exists;
    }
    
    /**
     * Create WooCommerce coupon from backend data
     *
     * @param array $coupon_data Coupon data from backend
     * @return int|false WooCommerce coupon ID or false on failure
     */
    public function create_coupon_from_backend($coupon_data) {
        if (empty($coupon_data['code'])) {
            return false;
        }

        $coupon_code = strtoupper(sanitize_text_field($coupon_data['code']));

        // Check if coupon already exists in WooCommerce
        $existing_coupon_id = wc_get_coupon_id_by_code($coupon_code);
        if ($existing_coupon_id) {
            return $existing_coupon_id;
        }

        try {
            $coupon = new WC_Coupon();

            // Set basic coupon properties
            $coupon->set_code($coupon_code);
            $coupon->set_description($coupon_data['description'] ?? 'AI Generated Coupon');

            // Set discount type and amount
            $discount_type = $coupon_data['discountType'] ?? $coupon_data['discount_type'] ?? 'percent';
            $amount = floatval($coupon_data['amount'] ?? $coupon_data['discount_value'] ?? 0);

            // Map backend discount types to WooCommerce types
            // ✅ FIX: For 'fixed' discount, check if it has product restrictions to determine fixed_cart vs fixed_product
            $wc_discount_type = 'percent';
            $has_product_ids = !empty($coupon_data['productIds']) || !empty($coupon_data['includeProductIds']) || !empty($coupon_data['product_ids']) || !empty($coupon_data['targetProductIds']);

            if ($discount_type === 'percentage' || $discount_type === 'percent') {
                $wc_discount_type = 'percent';
            } elseif ($discount_type === 'fixed_product') {
                $wc_discount_type = 'fixed_product';
            } elseif ($discount_type === 'fixed_cart') {
                $wc_discount_type = 'fixed_cart';
            } elseif ($discount_type === 'fixed') {
                // For generic 'fixed', determine based on whether specific products are targeted
                $wc_discount_type = $has_product_ids ? 'fixed_product' : 'fixed_cart';
            }

            $coupon->set_discount_type($wc_discount_type);
            $coupon->set_amount($amount);

            // Set usage restrictions
            $coupon->set_individual_use(true);
            $coupon->set_usage_limit(intval($coupon_data['usageLimit'] ?? $coupon_data['usage_limit'] ?? 1));
            $coupon->set_usage_limit_per_user(1);

            // Set minimum amount
            $min_amount = floatval($coupon_data['minimumAmount'] ?? $coupon_data['min_cart_amount'] ?? 0);
            if ($min_amount > 0) {
                $coupon->set_minimum_amount($min_amount);
            }

            // NOTE: maxDiscount is for AI decision-making (cap on percentage discount value)
            // It should NOT be set as WooCommerce's maximum_amount which means "maximum cart spend"
            // The AI already calculates the correct percentage based on maxDiscount cap
            // So we don't set any maximum_amount restriction on the WooCommerce coupon
            //
            // Example: Rule says 80% max discount, capped at 60€
            // AI calculates: for a 100€ product, 60€ cap = 60% actual discount
            // The coupon is created with 60% (or less), not 80%

            // Set expiry date
            if (!empty($coupon_data['expiresAt']) || !empty($coupon_data['expiry_date'])) {
                $expiry_str = $coupon_data['expiresAt'] ?? $coupon_data['expiry_date'];
                $expiry_date = new DateTime($expiry_str);
                $coupon->set_date_expires($expiry_date);
            } else {
                // Default: 24 hours from now
                $expiry_date = new DateTime();
                $expiry_date->add(new DateInterval('P1D'));
                $coupon->set_date_expires($expiry_date);
            }

            // Set product restrictions if provided (check multiple field name variants)
            $product_ids = $coupon_data['productIds'] ?? $coupon_data['includeProductIds'] ?? $coupon_data['product_ids'] ?? [];
            if (!empty($product_ids) && is_array($product_ids)) {
                // Convert shop-prefixed IDs to WooCommerce product IDs
                $wc_product_ids = array();
                foreach ($product_ids as $product_id) {
                    // Extract numeric ID from formats like "shop_xxx_123" or just "123"
                    if (preg_match('/_(\d+)$/', $product_id, $matches)) {
                        $wc_product_ids[] = intval($matches[1]);
                    } elseif (is_numeric($product_id)) {
                        $wc_product_ids[] = intval($product_id);
                    }
                }
                if (!empty($wc_product_ids)) {
                    $coupon->set_product_ids($wc_product_ids);
                }
            }

            // Set category restrictions if provided (check multiple field name variants)
            $category_ids = $coupon_data['categoryIds'] ?? $coupon_data['includeCategoryIds'] ?? $coupon_data['category_ids'] ?? [];
            if (!empty($category_ids) && is_array($category_ids)) {
                $wc_category_ids = array_map('intval', $category_ids);
                $coupon->set_product_categories($wc_category_ids);
            }

            // Save the coupon
            $coupon_id = $coupon->save();

            if ($coupon_id) {
                // Record coupon in WordPress tracking table for analytics
                global $wpdb;
                $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

                // Get expiry date - try multiple sources
                $expiry_str = null;

                // First try from WC coupon
                $expiry_datetime = $coupon->get_date_expires();
                if ($expiry_datetime) {
                    $expiry_str = $expiry_datetime->date('Y-m-d H:i:s');
                }

                // Fallback to original coupon_data
                if (empty($expiry_str)) {
                    if (!empty($coupon_data['expiresAt'])) {
                        try {
                            $dt = new DateTime($coupon_data['expiresAt']);
                            $expiry_str = $dt->format('Y-m-d H:i:s');
                        } catch (Exception $e) {
                            // Ignore parsing errors
                        }
                    } elseif (!empty($coupon_data['expiry_date'])) {
                        $expiry_str = $coupon_data['expiry_date'];
                    }
                }

                // Final fallback: 24 hours from now
                if (empty($expiry_str)) {
                    $expiry_str = date('Y-m-d H:i:s', strtotime('+24 hours'));
                }

                $wpdb->insert(
                    $coupons_table,
                    array(
                        'coupon_code' => $coupon_code,
                        'wc_coupon_id' => $coupon_id,
                        'session_id' => $coupon_data['sessionId'] ?? null,
                        'user_id' => $coupon_data['userId'] ?? null,
                        'discount_type' => $coupon_data['discountType'] ?? 'percentage',
                        'discount_value' => floatval($coupon_data['amount'] ?? 0),
                        'expiry_date' => $expiry_str,
                        'status' => 'active',
                        'is_used' => 0,
                        'created_at' => current_time('mysql')
                    ),
                    array('%s', '%d', '%s', '%s', '%s', '%f', '%s', '%s', '%d', '%s')
                );

                return $coupon_id;
            } else {
                return false;
            }

        } catch (Exception $e) {
            return false;
        }
    }

    /**
     * Validate AI generated coupon
     */
    public function validate_ai_coupon($is_valid, $coupon) {
        global $wpdb;

        $coupon_code = $coupon->get_code();

        // WooCommerce lowercases coupon codes, so convert to uppercase for comparison
        $coupon_code_upper = strtoupper($coupon_code);

        // Check if it's an AI generated coupon (AI_ prefix)
        if (strpos($coupon_code_upper, 'AI_') !== 0) {
            return $is_valid;
        }

        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Query with uppercase code (as stored in DB)
        $ai_coupon = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT * FROM $coupons_table WHERE coupon_code = %s",
                $coupon_code_upper
            )
        );

        if (!$ai_coupon) {
            // Coupon not found in our tracking table - let WooCommerce handle validation
            return $is_valid;
        }

        // Check if expired (ignore invalid dates like 1970-01-01 which indicate parsing failure)
        $expiry_timestamp = strtotime($ai_coupon->expiry_date);
        // Only check expiry if it's a valid date (after year 2000)
        if (!empty($ai_coupon->expiry_date) && $expiry_timestamp > 946684800 && $expiry_timestamp < time()) {
            return false;
        }

        // Check if already used (if usage limit is 1)
        if ($ai_coupon->usage_limit == 1 && $ai_coupon->is_used) {
            return false;
        }

        // Check usage count
        if ($ai_coupon->usage_count >= $ai_coupon->usage_limit) {
            return false;
        }

        return $is_valid;
    }

    /**
     * Track coupon application (when added to cart)
     * NOTE: This does NOT mark as "used" - that happens on order completion
     */
    public function track_coupon_application($coupon_code) {
        global $wpdb;

        // Only track coupons starting with 'AI_' (our AI-generated coupons)
        $coupon_upper = strtoupper($coupon_code);
        if (strpos($coupon_upper, 'AI_') !== 0) {
            return; // Not our coupon, skip
        }

        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Just log that coupon was applied, don't mark as used yet
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE $coupons_table
                 SET status = 'applied'
                 WHERE coupon_code = %s AND status = 'active'",
                strtoupper($coupon_code)
            )
        );
    }

    /**
     * Track actual coupon USAGE when order is processed
     * This is the REAL usage tracking with actual discount amounts
     */
    public function track_coupon_order_usage($order_id, $posted_data, $order) {
        // CRITICAL: Wrap everything in try-catch to NEVER block checkout
        try {
            global $wpdb;

            if (!$order_id) {
                return;
            }

            // Get the order
            if (!is_object($order)) {
                $order = wc_get_order($order_id);
            }

            if (!$order) {
                return;
            }

            // Get coupons used in this order
            $used_coupons = $order->get_coupon_codes();

            if (empty($used_coupons)) {
                return;
            }

            $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

            foreach ($used_coupons as $coupon_code) {
                // Only track coupons starting with 'AI_' (our AI-generated coupons)
                // WooCommerce automatically converts coupon codes to lowercase
                $coupon_upper = strtoupper($coupon_code);
                if (strpos($coupon_upper, 'AI_') !== 0) {
                    continue; // Not our coupon, skip
                }

                // Our coupons are stored as uppercase (AI_XXXXXXXX) in the DB
                $coupon_code_normalized = $coupon_upper;

                // Get the actual discount amount for this coupon from the order
                $discount_amount = 0;
                foreach ($order->get_items('coupon') as $item_id => $item) {
                    if ($item->get_code() === $coupon_code) {
                        $discount_amount = abs(floatval($item->get_discount()));
                        break;
                    }
                }

                // Update tracking table with REAL usage data
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE $coupons_table
                         SET usage_count = usage_count + 1,
                             is_used = 1,
                             used_at = NOW(),
                             order_id = %d,
                             actual_discount_amount = %f,
                             status = CASE
                                 WHEN usage_count + 1 >= usage_limit THEN 'used'
                                 ELSE 'active'
                             END
                         WHERE coupon_code = %s",
                        $order_id,
                        $discount_amount,
                        $coupon_code_normalized
                    )
                );

                // Queue backend notification for later (don't block checkout)
                // The actual API call will happen via shutdown hook
                $this->queue_backend_notification($coupon_upper, $order_id, $discount_amount);
            }
        } catch (Exception $e) {
            error_log('ConvertyBot coupon tracking EXCEPTION: ' . $e->getMessage());
        } catch (Error $e) {
            error_log('ConvertyBot coupon tracking ERROR: ' . $e->getMessage());
        }

        // Update session with coupon usage
        $coupon_data = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT session_id FROM $coupons_table WHERE coupon_code = %s",
                $used_coupons[0]
            )
        );

        if ($coupon_data) {
            $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';

            $existing_coupons = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT coupons_generated FROM $sessions_table WHERE session_id = %s",
                    $coupon_data->session_id
                )
            );

            $coupons_array = $existing_coupons ? json_decode($existing_coupons, true) : array();
            if (!in_array($used_coupons[0], $coupons_array)) {
                $coupons_array[] = $used_coupons[0];
            }

            $wpdb->update(
                $sessions_table,
                array('coupons_generated' => json_encode($coupons_array)),
                array('session_id' => $coupon_data->session_id)
            );
        }
    }

    /**
     * Track coupon usage when order is marked as completed
     * This ensures we track even if order was pending/processing first
     */
    public function track_coupon_order_completion($order_id) {
        global $wpdb;

        try {
            if (!$order_id) {
                return;
            }

            $order = wc_get_order($order_id);

            if (!$order) {
                return;
            }

            // Get coupons used in this order
            $used_coupons = $order->get_coupon_codes();

            if (empty($used_coupons)) {
                return;
            }

            $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

            foreach ($used_coupons as $coupon_code) {
                // Only track coupons starting with 'AI_' (WooCommerce lowercases codes)
                $coupon_upper = strtoupper($coupon_code);
                if (strpos($coupon_upper, 'AI_') !== 0) {
                    continue; // Not our coupon, skip
                }

                // Check if already marked as used
                $already_tracked = $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT is_used FROM $coupons_table WHERE coupon_code = %s",
                        $coupon_upper
                    )
                );

                // If already marked as used, skip
                if ($already_tracked) {
                    continue;
                }

                // Get the actual discount amount
                $discount_amount = 0;
                foreach ($order->get_items('coupon') as $item_id => $item) {
                    if (strtoupper($item->get_code()) === $coupon_upper) {
                        $discount_amount = abs(floatval($item->get_discount()));
                        break;
                    }
                }

                // Mark as used with actual discount
                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE $coupons_table
                         SET is_used = 1,
                             used_at = NOW(),
                             order_id = %d,
                             actual_discount_amount = %f,
                             status = 'used'
                         WHERE coupon_code = %s",
                        $order_id,
                        $discount_amount,
                        $coupon_upper
                    )
                );

                // Queue backend notification (don't block)
                $this->queue_backend_notification($coupon_upper, $order_id, $discount_amount);
            }
        } catch (Exception $e) {
            error_log('ConvertyBot coupon completion tracking error: ' . $e->getMessage());
        } catch (Error $e) {
            error_log('ConvertyBot coupon completion tracking error: ' . $e->getMessage());
        }
    }

    /**
     * Queue backend notification for processing outside of checkout
     * This prevents checkout from hanging due to slow API calls
     */
    private function queue_backend_notification($coupon_code, $order_id, $discount_amount) {
        // Store in a transient queue
        $queue = get_option('convertybot_coupon_notify_queue', array());
        $queue[] = array(
            'coupon_code' => $coupon_code,
            'order_id' => $order_id,
            'discount_amount' => $discount_amount,
            'queued_at' => current_time('mysql')
        );
        update_option('convertybot_coupon_notify_queue', $queue);

        // Schedule immediate processing via shutdown hook (after checkout completes)
        if (!has_action('shutdown', array($this, 'process_notification_queue'))) {
            add_action('shutdown', array($this, 'process_notification_queue'));
        }
    }

    /**
     * Process the notification queue (runs after checkout completes)
     */
    public function process_notification_queue() {
        $queue = get_option('convertybot_coupon_notify_queue', array());

        if (empty($queue)) {
            return;
        }

        foreach ($queue as $notification) {
            $this->notify_backend_coupon_used(
                $notification['coupon_code'],
                $notification['order_id'],
                $notification['discount_amount']
            );
        }

        // Clear the queue
        update_option('convertybot_coupon_notify_queue', array());
    }

    /**
     * Notify backend API that a coupon was used
     * This is critical to prevent AI from re-offering used coupons
     */
    private function notify_backend_coupon_used($coupon_code, $order_id, $discount_amount) {
        try {
            // Get options DIRECTLY from WordPress (safer during checkout)
            $options = get_option('convertybot_options', array());

            // Get API URL
            $api_url = isset($options['api_url']) ? $options['api_url'] : 'https://api.convertybot.com/api';

            // Get and decrypt API key
            $api_key_encrypted = isset($options['api_key']) ? $options['api_key'] : '';
            $api_key = '';

            if (!empty($api_key_encrypted)) {
                // Try to decrypt using plugin if available
                if (function_exists('convertybot') && method_exists(convertybot(), 'decrypt_api_key')) {
                    $api_key = convertybot()->decrypt_api_key($api_key_encrypted);
                } else {
                    // Fallback: use directly (might be unencrypted)
                    $api_key = $api_key_encrypted;
                }
            }

            if (empty($api_url) || empty($api_key)) {
                return false;
            }

            // Remove trailing slash from API URL
            $api_url = rtrim($api_url, '/');

            // Build the webhook URL
            $webhook_url = $api_url . '/webhooks/woocommerce/coupon/used';

            $payload = array(
                'coupon_code' => $coupon_code,
                'order_id' => $order_id,
                'discount_amount' => $discount_amount,
                'used_at' => current_time('mysql'),
                'shop_url' => get_site_url()
            );

            // Use SHORT timeout - if backend is slow, don't block forever
            // 2 second timeout is enough for a healthy API
            $response = wp_remote_post($webhook_url, array(
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $api_key
                ),
                'body' => json_encode($payload),
                'timeout' => 2,
                'sslverify' => false
            ));

            if (is_wp_error($response)) {
                return false;
            }

            $status_code = wp_remote_retrieve_response_code($response);

            return ($status_code === 200);
        } catch (Exception $e) {
            return false;
        } catch (Error $e) {
            return false;
        }
    }

    /**
     * Get coupon rules
     */
    public function get_coupon_rules($active_only = true) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_coupon_rules';
        $where = $active_only ? 'WHERE is_active = 1' : '';
        
        return $wpdb->get_results(
            "SELECT * FROM $table $where ORDER BY created_at DESC"
        );
    }
    
    /**
     * Create coupon rule
     */
    public function create_coupon_rule($rule_data) {
        global $wpdb;
        
        $table = $wpdb->prefix . 'convertybot_coupon_rules';
        
        $defaults = array(
            'rule_name' => '',
            'rule_type' => 'cart_total',
            'target_ids' => null,
            'discount_type' => 'percentage',
            'discount_value' => 10.00,
            'max_discount' => null,
            'min_cart_amount' => 0.00,
            'usage_limit' => 1,
            'expiry_hours' => 24,
            'conditions' => null,
            'is_active' => 1,
            'min_engagement_score' => 0,
            'min_time_spent' => 0,
            'min_clicks' => 0,
            'min_messages' => 0
        );

        $data = wp_parse_args($rule_data, $defaults);
        
        // Validate data
        $data['rule_name'] = sanitize_text_field($data['rule_name']);
        $data['rule_type'] = in_array($data['rule_type'], array('category', 'product', 'cart_total')) ? $data['rule_type'] : 'cart_total';
        $data['discount_type'] = in_array($data['discount_type'], array('percentage', 'fixed')) ? $data['discount_type'] : 'percentage';
        $data['discount_value'] = floatval($data['discount_value']);
        $data['max_discount'] = $data['max_discount'] ? floatval($data['max_discount']) : null;
        $data['min_cart_amount'] = floatval($data['min_cart_amount']);
        $data['usage_limit'] = intval($data['usage_limit']);
        $data['expiry_hours'] = intval($data['expiry_hours']);
        $data['is_active'] = (int) (bool) $data['is_active'];
        $data['min_engagement_score'] = intval($data['min_engagement_score']);
        $data['min_time_spent'] = intval($data['min_time_spent']);
        $data['min_clicks'] = intval($data['min_clicks']);
        $data['min_messages'] = intval($data['min_messages']);
        
        if (is_array($data['conditions'])) {
            $data['conditions'] = json_encode($data['conditions']);
        }

        $result = $wpdb->insert($table, $data);

        if ($result === false) {
            return false;
        }

        $rule_id = $wpdb->insert_id;

        // Sync to backend MongoDB
        $this->sync_rule_to_backend($rule_id, $data);

        return $result;
    }

    /**
     * Sync coupon rule to backend Node.js (MongoDB)
     */
    private function sync_rule_to_backend($rule_id, $rule_data) {
        try {
            $plugin = convertybot();
            $options = $plugin->get_options();
            $api_url = $plugin->get_api_url();
            $api_key = isset($options['api_key']) ? $options['api_key'] : '';

            if (empty($api_url) || empty($api_key)) {
                return;
            }

            // Convert WordPress rule format to backend format
            // ✅ No siteId needed - backend gets it from API key authentication
            $discount_value = (float) $rule_data['discount_value'];
            $max_discount = !empty($rule_data['max_discount']) ? (float) $rule_data['max_discount'] : $discount_value;

            $backend_rule = array(
                'id' => 'wp_rule_' . $rule_id,
                'name' => $rule_data['rule_name'],
                'description' => 'Auto-synced from WordPress: ' . $rule_data['rule_name'],
                'isActive' => (bool) $rule_data['is_active'],
                'discountType' => $rule_data['discount_type'], // 'percentage' or 'fixed'
                'discountValue' => $discount_value, // The actual discount amount (e.g., 10 for 10% or $10)
                'maxDiscount' => $max_discount, // Maximum discount cap (for percentage discounts)
                'usageLimit' => (int) $rule_data['usage_limit'],
                'validityDays' => max(1, round((int) $rule_data['expiry_hours'] / 24)),
                'triggers' => array(),
                'conditions' => array(),
                'targetProductIds' => array(), // Product IDs for WooCommerce restrictions
                'targetCategoryIds' => array() // Category IDs for WooCommerce restrictions
            );

            // Add triggers based on rule_data

            // ✅ FIX: Add min_engagement_score as engagement_score trigger
            if (isset($rule_data['min_engagement_score']) && $rule_data['min_engagement_score'] > 0) {
                $backend_rule['triggers'][] = array(
                    'type' => 'engagement_score',
                    'value' => (int) $rule_data['min_engagement_score'],
                    'operator' => 'gte'
                );
            }

            if (isset($rule_data['min_time_spent']) && $rule_data['min_time_spent'] > 0) {
                $backend_rule['triggers'][] = array(
                    'type' => 'time_spent',
                    'value' => (int) $rule_data['min_time_spent'],
                    'operator' => 'gte'
                );
            }

            // NOTE: min_clicks is NOT synced to backend (see TRIGGER_SYSTEM_ANALYSIS.md)
            // Reason: min_clicks is raw click count, but backend's product_interest trigger
            // checks "number of different products user is interested in", which is different.
            // The engagement_score trigger already factors in click behavior.
            // If you need click-based filtering, use min_engagement_score instead.

            // ✅ NEW: Add min_messages as message_count trigger
            if (isset($rule_data['min_messages']) && $rule_data['min_messages'] > 0) {
                $backend_rule['triggers'][] = array(
                    'type' => 'message_count',
                    'value' => (int) $rule_data['min_messages'],
                    'operator' => 'gte'
                );
            }

            // Add conditions based on rule type
            // ✅ FIX: target_ids is stored as comma-separated string in DB, need to explode it
            if ($rule_data['rule_type'] === 'product' && !empty($rule_data['target_ids'])) {
                // Parse target_ids - could be comma-separated string or already an array
                $product_ids = is_array($rule_data['target_ids'])
                    ? $rule_data['target_ids']
                    : array_filter(array_map('intval', explode(',', $rule_data['target_ids'])));

                // Add product IDs for WooCommerce coupon restrictions
                foreach ($product_ids as $product_id) {
                    if ($product_id > 0) {
                        $backend_rule['targetProductIds'][] = (int) $product_id;
                    }
                }

                // Get product names from WooCommerce for conversation conditions
                // This helps the AI understand what products the coupon applies to
                foreach ($product_ids as $product_id) {
                    if ($product_id > 0) {
                        $product = wc_get_product($product_id);
                        if ($product) {
                            $backend_rule['conditions'][] = array(
                                'type' => 'product',
                                'operator' => 'eq',
                                'value' => $product->get_name()
                            );
                        }
                    }
                }
            }

            // Add category restrictions if rule type is category
            if ($rule_data['rule_type'] === 'category' && !empty($rule_data['target_ids'])) {
                // Parse target_ids - could be comma-separated string or already an array
                $category_ids = is_array($rule_data['target_ids'])
                    ? $rule_data['target_ids']
                    : array_filter(array_map('intval', explode(',', $rule_data['target_ids'])));

                foreach ($category_ids as $category_id) {
                    if ($category_id > 0) {
                        $backend_rule['targetCategoryIds'][] = (int) $category_id;

                        // Get category name for AI conversation conditions
                        $category = get_term($category_id, 'product_cat');
                        if ($category && !is_wp_error($category)) {
                            $backend_rule['conditions'][] = array(
                                'type' => 'category',
                                'operator' => 'eq',
                                'value' => $category->name
                            );
                        }
                    }
                }
            }

            // Send to backend using PUT to update existing rule (no siteId in URL - backend gets it from API key)
            $backend_rule_id = 'wp_rule_' . $rule_id;
            $full_url = $api_url . '/admin/rules/' . $backend_rule_id;

            // Use PUT method to update the existing rule
            $response = wp_remote_request($full_url, array(
                'method' => 'PUT',
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $api_key
                ),
                'body' => json_encode($backend_rule),
                'timeout' => 15,
                'sslverify' => false
            ));

            if (is_wp_error($response)) {
                return;
            }

        } catch (Exception $e) {
            return;
        }
    }
    
    /**
     * Update coupon rule
     */
    public function update_coupon_rule($rule_id, $rule_data) {
        global $wpdb;

        $table = $wpdb->prefix . 'convertybot_coupon_rules';

        // Validate data (similar to create_coupon_rule)
        if (isset($rule_data['rule_name'])) {
            $rule_data['rule_name'] = sanitize_text_field($rule_data['rule_name']);
        }

        if (isset($rule_data['rule_type'])) {
            $rule_data['rule_type'] = in_array($rule_data['rule_type'], array('category', 'product', 'cart_total')) ? $rule_data['rule_type'] : 'cart_total';
        }

        if (isset($rule_data['discount_type'])) {
            $rule_data['discount_type'] = in_array($rule_data['discount_type'], array('percentage', 'fixed')) ? $rule_data['discount_type'] : 'percentage';
        }

        if (isset($rule_data['discount_value'])) {
            $rule_data['discount_value'] = floatval($rule_data['discount_value']);
        }

        if (isset($rule_data['conditions']) && is_array($rule_data['conditions'])) {
            $rule_data['conditions'] = json_encode($rule_data['conditions']);
        }

        $result = $wpdb->update(
            $table,
            $rule_data,
            array('id' => intval($rule_id))
        );

        // ✅ FIX: Sync to backend MongoDB after update
        if ($result !== false) {
            // Get the full rule data from database to sync
            $full_rule_data = $wpdb->get_row(
                $wpdb->prepare("SELECT * FROM $table WHERE id = %d", $rule_id),
                ARRAY_A
            );

            if ($full_rule_data) {
                $this->sync_rule_to_backend($rule_id, $full_rule_data);
            }
        }

        return $result;
    }
    
    /**
     * Delete coupon rule
     */
    public function delete_coupon_rule($rule_id) {
        global $wpdb;

        $table = $wpdb->prefix . 'convertybot_coupon_rules';

        // Sync deletion to backend MongoDB BEFORE deleting from WordPress
        // This ensures backend stops generating coupons for this rule
        $this->sync_delete_rule_to_backend($rule_id);

        return $wpdb->delete(
            $table,
            array('id' => intval($rule_id))
        );
    }

    /**
     * Sync rule deletion to backend MongoDB
     */
    private function sync_delete_rule_to_backend($rule_id) {
        try {
            $plugin = convertybot();
            $options = $plugin->get_options();
            $api_url = $plugin->get_api_url();
            $api_key = isset($options['api_key']) ? $options['api_key'] : '';

            if (empty($api_url) || empty($api_key)) {
                return;
            }

            // WordPress rule IDs are prefixed with 'wp_rule_' in MongoDB
            $backend_rule_id = 'wp_rule_' . $rule_id;

            // Backend endpoint: DELETE /admin/rules/:siteId?/:ruleId
            // siteId is obtained from API key authentication, so we don't need it in URL
            $delete_url = $api_url . '/admin/rules/' . $backend_rule_id;

            $response = wp_remote_request($delete_url, array(
                'method' => 'DELETE',
                'headers' => array(
                    'Content-Type' => 'application/json',
                    'X-API-Key' => $api_key
                ),
                'timeout' => 15,
                'sslverify' => false
            ));

            if (is_wp_error($response)) {
                return;
            }
        } catch (Exception $e) {
            return;
        }
    }
    
    /**
     * Clean up expired coupons
     */
    public function cleanup_expired_coupons() {
        global $wpdb;
        
        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
        
        // Get expired coupons
        $expired_coupons = $wpdb->get_results(
            "SELECT * FROM $coupons_table WHERE expiry_date < NOW() AND status = 'active'"
        );
        
        foreach ($expired_coupons as $coupon) {
            // Mark as expired in our table
            $wpdb->update(
                $coupons_table,
                array('status' => 'expired'),
                array('id' => $coupon->id)
            );
            
            // Delete WooCommerce coupon
            if ($coupon->wc_coupon_id) {
                wp_delete_post($coupon->wc_coupon_id, true);
            }
        }
    }
    
    /**
     * Get coupon usage statistics
     * Note: This returns ALL TIME stats, not limited to a specific period
     */
    public function get_coupon_stats($days = 0) {
        global $wpdb;

        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Get ALL TIME basic coupon stats (no date filter)
        $stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as total_generated,
                COUNT(CASE WHEN is_used = 1 THEN 1 END) as total_used,
                COUNT(CASE WHEN status = 'expired' THEN 1 END) as total_expired,
                AVG(discount_value) as avg_discount_value,
                SUM(CASE WHEN is_used = 1 AND actual_discount_amount IS NOT NULL
                         THEN actual_discount_amount
                         ELSE 0 END) as total_discount_given,
                COUNT(CASE WHEN order_id IS NOT NULL THEN 1 END) as total_orders_with_coupons
             FROM $coupons_table"
        );

        // Calculate AI-generated revenue (ALL TIME - no day limit)
        $stats->ai_generated_revenue = $this->calculate_ai_generated_revenue(0);

        return $stats;
    }

    /**
     * Calculate revenue from orders that used AI-generated coupons
     *
     * IMPORTANT: This is DIFFERENT from total AI-assisted revenue (shown on Analytics page)
     * Here we ONLY count revenue from orders where an AI coupon was actually used
     *
     * This gives the admin a clear picture of:
     * - How much revenue was directly attributed to coupon usage
     * - The ROI of their coupon strategy (revenue vs discounts given)
     *
     * @param int $days Number of days to look back (0 = all time)
     */
    private function calculate_ai_generated_revenue($days = 0) {
        // ONLY use WordPress DB - count revenue from orders WITH AI COUPONS
        // We do NOT call backend API here because that shows ALL AI-assisted revenue
        // which includes users who chatted with AI but didn't use a coupon
        return $this->get_coupon_orders_revenue($days);
    }

    /**
     * Get revenue from orders where AI-generated coupons were actually used
     * This is the coupon-specific revenue attribution
     *
     * @param int $days Number of days to look back (0 = all time)
     */
    private function get_coupon_orders_revenue($days = 0) {
        global $wpdb;

        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';

        // Get all order IDs that used AI coupons
        if ($days <= 0) {
            // ALL TIME - no date filter
            $order_ids = $wpdb->get_col(
                "SELECT DISTINCT order_id
                 FROM $coupons_table
                 WHERE order_id IS NOT NULL
                   AND is_used = 1"
            );
        } else {
            // Specific period
            $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));
            $order_ids = $wpdb->get_col(
                $wpdb->prepare(
                    "SELECT DISTINCT order_id
                     FROM $coupons_table
                     WHERE order_id IS NOT NULL
                       AND is_used = 1
                       AND DATE(created_at) >= %s",
                    $start_date
                )
            );
        }

        if (empty($order_ids)) {
            return 0;
        }

        // Calculate total revenue from these orders using WooCommerce
        $total_revenue = 0;

        foreach ($order_ids as $order_id) {
            $order = wc_get_order($order_id);
            if ($order) {
                // Get order total (this is the amount after discount)
                $total_revenue += floatval($order->get_total());
            }
        }

        return $total_revenue;
    }
}