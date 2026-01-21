<?php
/**
 * Analytics class
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

class ConvertyBot_Analytics {
    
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
        // Schedule daily analytics aggregation
        add_action('convertybot_daily_analytics', array($this, 'aggregate_daily_analytics'));
        
        if (!wp_next_scheduled('convertybot_daily_analytics')) {
            wp_schedule_event(time(), 'daily', 'convertybot_daily_analytics');
        }
        
        // Clean up old sessions periodically
        add_action('convertybot_cleanup_sessions', array($this, 'cleanup_old_sessions'));
        
        if (!wp_next_scheduled('convertybot_cleanup_sessions')) {
            wp_schedule_event(time(), 'weekly', 'convertybot_cleanup_sessions');
        }
    }
    
    /**
     * Get analytics data for date range
     */
    public function get_analytics_data($start_date, $end_date = null) {
        global $wpdb;
        
        if (!$end_date) {
            $end_date = gmdate('Y-m-d');
        }
        
        $table = $wpdb->prefix . 'convertybot_analytics';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $data = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM $table 
                 WHERE date_recorded >= %s AND date_recorded <= %s 
                 ORDER BY date_recorded ASC",
                $start_date,
                $end_date
            )
        );
        
        return $data;
    }
    
    /**
     * Get session statistics
     */
    public function get_session_stats($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as total_sessions,
                    COUNT(CASE WHEN status = 'active' THEN 1 END) as active_sessions,
                    COUNT(CASE WHEN status = 'ended' THEN 1 END) as completed_sessions,
                    COUNT(CASE WHEN status = 'abandoned' THEN 1 END) as abandoned_sessions,
                    AVG(total_messages) as avg_messages,
                    AVG(TIMESTAMPDIFF(SECOND, started_at, COALESCE(ended_at, NOW()))) as avg_duration,
                    AVG(user_rating) as avg_rating,
                    SUM(conversion_value) as total_revenue
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s",
                $start_date
            )
        );
        
        return $stats;
    }
    
    /**
     * Get conversion funnel data
     */
    public function get_conversion_funnel($days = 30) {
        global $wpdb;
        
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $funnel = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(DISTINCT s.session_id) as sessions,
                    COUNT(DISTINCT CASE WHEN s.total_messages > 0 THEN s.session_id END) as chat_initiated,
                    COUNT(DISTINCT e.session_id) as products_viewed,
                    COUNT(DISTINCT CASE WHEN e.add_to_cart = 1 THEN e.session_id END) as add_to_cart,
                    COUNT(DISTINCT CASE WHEN e.purchase = 1 THEN e.session_id END) as purchases,
                    COUNT(DISTINCT CASE WHEN s.conversion_value > 0 THEN s.session_id END) as conversions
                 FROM $sessions_table s
                 LEFT JOIN $engagement_table e ON s.session_id = e.session_id
                 WHERE DATE(s.started_at) >= %s",
                $start_date
            )
        );
        
        return $funnel;
    }
    
    /**
     * Get top performing products
     */
    public function get_top_products($days = 30, $limit = 10) {
        global $wpdb;
        
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $products = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    e.product_id,
                    COUNT(DISTINCT e.session_id) as sessions,
                    SUM(e.time_spent) as total_time_spent,
                    AVG(e.time_spent) as avg_time_spent,
                    SUM(e.clicks_count) as total_clicks,
                    AVG(e.clicks_count) as avg_clicks,
                    AVG(e.scroll_percentage) as avg_scroll,
                    COUNT(CASE WHEN e.add_to_cart = 1 THEN 1 END) as add_to_cart_count,
                    COUNT(CASE WHEN e.purchase = 1 THEN 1 END) as purchase_count,
                    (COUNT(CASE WHEN e.purchase = 1 THEN 1 END) / COUNT(DISTINCT e.session_id) * 100) as conversion_rate
                 FROM $engagement_table e
                 INNER JOIN $sessions_table s ON e.session_id = s.session_id
                 WHERE DATE(s.started_at) >= %s
                 GROUP BY e.product_id
                 ORDER BY sessions DESC, conversion_rate DESC
                 LIMIT %d",
                $start_date,
                $limit
            )
        );
        
        // Enrich with product data
        foreach ($products as &$product) {
            $wc_product = wc_get_product($product->product_id);
            if ($wc_product) {
                $product->product_name = $wc_product->get_name();
                $product->product_price = $wc_product->get_price();
                $product->product_image = wp_get_attachment_image_url($wc_product->get_image_id(), 'thumbnail');
            }
        }
        
        return $products;
    }
    
    /**
     * Get hourly activity pattern
     */
    public function get_hourly_pattern($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $pattern = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    HOUR(started_at) as hour,
                    COUNT(*) as session_count,
                    AVG(total_messages) as avg_messages,
                    COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as conversions
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s
                 GROUP BY HOUR(started_at)
                 ORDER BY hour",
                $start_date
            )
        );
        
        // Fill in missing hours with 0 values
        $hourly_data = array();
        for ($i = 0; $i < 24; $i++) {
            $hourly_data[$i] = array(
                'hour' => $i,
                'session_count' => 0,
                'avg_messages' => 0,
                'conversions' => 0
            );
        }
        
        foreach ($pattern as $data) {
            $hourly_data[$data->hour] = array(
                'hour' => intval($data->hour),
                'session_count' => intval($data->session_count),
                'avg_messages' => floatval($data->avg_messages),
                'conversions' => intval($data->conversions)
            );
        }
        
        return array_values($hourly_data);
    }
    
    /**
     * Get user satisfaction metrics
     */
    public function get_satisfaction_metrics($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $ratings = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT 
                    user_rating,
                    COUNT(*) as count
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND user_rating IS NOT NULL
                 GROUP BY user_rating
                 ORDER BY user_rating",
                $start_date
            )
        );
        
        $total_rated = array_sum(array_column($ratings, 'count'));
        $weighted_sum = 0;
        
        foreach ($ratings as $rating) {
            $weighted_sum += $rating->user_rating * $rating->count;
        }
        
        $avg_rating = $total_rated > 0 ? $weighted_sum / $total_rated : 0;

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $feedback = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT user_rating, user_feedback, started_at 
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND user_feedback IS NOT NULL AND user_feedback != ''
                 ORDER BY started_at DESC
                 LIMIT 10",
                $start_date
            )
        );
        
        return array(
            'average_rating' => round($avg_rating, 2),
            'total_ratings' => $total_rated,
            'rating_distribution' => $ratings,
            'recent_feedback' => $feedback
        );
    }
    
    /**
     * Aggregate daily analytics
     */
    public function aggregate_daily_analytics() {
        global $wpdb;
        
        $yesterday = gmdate('Y-m-d', strtotime('yesterday'));
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';
        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
        $analytics_table = $wpdb->prefix . 'convertybot_analytics';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $existing = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT id FROM $analytics_table WHERE date_recorded = %s",
                $yesterday
            )
        );
        
        if ($existing) {
            return; // Already aggregated
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $session_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as total_sessions,
                    COUNT(CASE WHEN status = 'active' THEN 1 END) as active_sessions,
                    COUNT(CASE WHEN status = 'ended' THEN 1 END) as completed_sessions,
                    COUNT(CASE WHEN status = 'abandoned' THEN 1 END) as abandoned_sessions,
                    AVG(TIMESTAMPDIFF(SECOND, started_at, COALESCE(ended_at, NOW()))) as avg_session_duration,
                    AVG(user_rating) as avg_rating,
                    COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as total_conversions,
                    SUM(conversion_value) as conversion_value
                 FROM $sessions_table 
                 WHERE DATE(started_at) = %s",
                $yesterday
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $message_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as total_messages,
                    AVG(messages_per_session) as avg_messages_per_session
                 FROM (
                    SELECT session_id, COUNT(*) as messages_per_session
                    FROM $messages_table 
                    WHERE DATE(timestamp) = %s
                    GROUP BY session_id
                 ) as session_messages",
                $yesterday
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $engagement_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(DISTINCT product_id) as products_shown,
                    SUM(clicks_count) as products_clicked
                 FROM $engagement_table e
                 INNER JOIN $sessions_table s ON e.session_id = s.session_id
                 WHERE DATE(s.started_at) = %s",
                $yesterday
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $coupon_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as coupons_generated,
                    COUNT(CASE WHEN is_used = 1 THEN 1 END) as coupons_used
                 FROM $coupons_table 
                 WHERE DATE(created_at) = %s",
                $yesterday
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $wpdb->insert(
            $analytics_table,
            array(
                'date_recorded' => $yesterday,
                'total_sessions' => $session_stats->total_sessions ?? 0,
                'active_sessions' => $session_stats->active_sessions ?? 0,
                'completed_sessions' => $session_stats->completed_sessions ?? 0,
                'abandoned_sessions' => $session_stats->abandoned_sessions ?? 0,
                'total_messages' => $message_stats->total_messages ?? 0,
                'products_shown' => $engagement_stats->products_shown ?? 0,
                'products_clicked' => $engagement_stats->products_clicked ?? 0,
                'coupons_generated' => $coupon_stats->coupons_generated ?? 0,
                'coupons_used' => $coupon_stats->coupons_used ?? 0,
                'total_conversions' => $session_stats->total_conversions ?? 0,
                'conversion_value' => $session_stats->conversion_value ?? 0,
                'avg_session_duration' => $session_stats->avg_session_duration ?? 0,
                'avg_messages_per_session' => $message_stats->avg_messages_per_session ?? 0,
                'avg_rating' => $session_stats->avg_rating ?? 0
            )
        );
        
        // Also update WooCommerce analytics if available
        $this->update_woocommerce_analytics($yesterday);
    }
    
    /**
     * Update WooCommerce analytics integration
     */
    private function update_woocommerce_analytics($date) {
        if (!function_exists('wc_admin_connect_page')) {
            return; // WooCommerce Admin not available
        }
        
        // This would integrate with WooCommerce Analytics
        // Implementation depends on WC Admin API availability
    }
    
    /**
     * Clean up old sessions
     */
    public function cleanup_old_sessions() {
        global $wpdb;
        
        $cutoff_date = gmdate('Y-m-d H:i:s', strtotime('-90 days'));
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
        $engagement_table = $wpdb->prefix . 'convertybot_user_engagement';

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $old_sessions = $wpdb->get_col(
            $wpdb->prepare(
                "SELECT session_id FROM $sessions_table WHERE started_at < %s",
                $cutoff_date
            )
        );
        
        if (empty($old_sessions)) {
            return;
        }
        
        $session_placeholders = implode(',', array_fill(0, count($old_sessions), '%s'));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $messages_table WHERE session_id IN ($session_placeholders)",
                ...$old_sessions
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $engagement_table WHERE session_id IN ($session_placeholders)",
                ...$old_sessions
            )
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM $sessions_table WHERE started_at < %s",
                $cutoff_date
            )
        );
        
        // Clean up expired coupons
        $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $expired_coupons = $wpdb->get_col(
            "SELECT coupon_code FROM {$coupons_table} WHERE expiry_date < NOW() AND status != 'expired'"
        );

        if (!empty($expired_coupons)) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
            $wpdb->query(
                "UPDATE {$coupons_table} SET status = 'expired' WHERE expiry_date < NOW() AND status != 'expired'"
            );
            
            // Delete WooCommerce coupons
            foreach ($expired_coupons as $coupon_code) {
                $coupon = new WC_Coupon($coupon_code);
                if ($coupon->get_id()) {
                    wp_delete_post($coupon->get_id(), true);
                }
            }
        }
    }
    
    /**
     * Export analytics data
     */
    public function export_analytics_data($start_date, $end_date, $format = 'csv') {
        $data = $this->get_analytics_data($start_date, $end_date);
        
        if (empty($data)) {
            return false;
        }
        
        if ($format === 'csv') {
            return $this->export_to_csv($data);
        } elseif ($format === 'json') {
            return json_encode($data);
        }
        
        return false;
    }
    
    /**
     * Export data to CSV
     */
    private function export_to_csv($data) {
        $csv_output = '';
        
        // Headers
        $headers = array(
            'Date',
            'Total Sessions',
            'Active Sessions',
            'Completed Sessions',
            'Abandoned Sessions',
            'Total Messages',
            'Products Shown',
            'Products Clicked',
            'Coupons Generated',
            'Coupons Used',
            'Total Conversions',
            'Conversion Value',
            'Avg Session Duration',
            'Avg Messages per Session',
            'Avg Rating'
        );
        
        $csv_output .= implode(',', $headers) . "\n";
        
        // Data rows
        foreach ($data as $row) {
            $csv_row = array(
                $row->date_recorded,
                $row->total_sessions,
                $row->active_sessions,
                $row->completed_sessions,
                $row->abandoned_sessions,
                $row->total_messages,
                $row->products_shown,
                $row->products_clicked,
                $row->coupons_generated,
                $row->coupons_used,
                $row->total_conversions,
                $row->conversion_value,
                esc_html( gmdate('H:i:s', intval($row->avg_session_duration)) ),
                round($row->avg_messages_per_session, 2),
                round($row->avg_rating, 2)
            );
            
            $csv_output .= implode(',', $csv_row) . "\n";
        }
        
        return $csv_output;
    }
    
    /**
     * Get revenue trends data
     */
    public function get_revenue_trends($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $trends = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    DATE(started_at) as date,
                    SUM(conversion_value) as daily_revenue,
                    COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as daily_conversions,
                    AVG(conversion_value) as avg_order_value
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND conversion_value > 0
                 GROUP BY DATE(started_at)
                 ORDER BY date ASC",
                $start_date
            )
        );
        
        return $trends;
    }
    
    /**
     * Get device breakdown data
     */
    public function get_device_breakdown($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));
        
        // For now, return mock data since device info isn't stored in sessions
        // This should be enhanced to capture actual device data
        $devices = array(
            'mobile' => array(
                'count' => 1250,
                'percentage' => 62,
                'conversions' => 78,
                'revenue' => 12500
            ),
            'desktop' => array(
                'count' => 650,
                'percentage' => 32,
                'conversions' => 52,
                'revenue' => 15600
            ),
            'tablet' => array(
                'count' => 120,
                'percentage' => 6,
                'conversions' => 8,
                'revenue' => 2400
            )
        );
        
        return $devices;
    }
    
    /**
     * Get geographic data
     */
    public function get_geographic_data($days = 30) {
        global $wpdb;
        
        // For now, return mock geographic data
        // This should be enhanced with actual geographic tracking
        $geographic_data = array(
            'countries' => array(
                'US' => array('sessions' => 850, 'conversions' => 45, 'revenue' => 18500),
                'CA' => array('sessions' => 320, 'conversions' => 18, 'revenue' => 7200),
                'UK' => array('sessions' => 280, 'conversions' => 15, 'revenue' => 6800),
                'AU' => array('sessions' => 180, 'conversions' => 12, 'revenue' => 4200),
                'DE' => array('sessions' => 120, 'conversions' => 8, 'revenue' => 3600)
            ),
            'top_cities' => array(
                'New York' => 180,
                'Los Angeles' => 150,
                'Toronto' => 120,
                'London' => 110,
                'Sydney' => 90
            )
        );
        
        return $geographic_data;
    }
    
    /**
     * Get AI performance metrics
     */
    public function get_ai_performance_metrics($days = 30) {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $ai_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    AVG(user_rating) as avg_user_satisfaction,
                    AVG(total_messages) as avg_messages_per_session,
                    COUNT(CASE WHEN user_rating >= 4 THEN 1 END) / COUNT(*) * 100 as satisfaction_rate
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND user_rating IS NOT NULL",
                $start_date
            )
        );
        
        // Mock additional AI performance data
        $ai_performance = array(
            'accuracy' => 87.5,
            'response_time' => 1.2,
            'user_satisfaction' => floatval($ai_stats->avg_user_satisfaction ?? 4.2),
            'messages_per_session' => floatval($ai_stats->avg_messages_per_session ?? 4.2),
            'satisfaction_rate' => floatval($ai_stats->satisfaction_rate ?? 84.0),
            'successful_recommendations' => 76.3,
            'conversion_assistance_rate' => 23.8
        );
        
        return $ai_performance;
    }
    
    /**
     * Get real-time statistics
     */
    public function get_real_time_stats() {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        $messages_table = $wpdb->prefix . 'convertybot_chat_messages';
        
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $active_sessions = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$sessions_table}
             WHERE status = 'active' AND started_at >= DATE_SUB(NOW(), INTERVAL 30 MINUTE)"
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $recent_messages = $wpdb->get_var(
            "SELECT COUNT(*) FROM {$messages_table}
             WHERE timestamp >= DATE_SUB(NOW(), INTERVAL 1 HOUR)"
        );

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $today_stats = $wpdb->get_row(
            "SELECT
                COUNT(*) as sessions_today,
                COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as conversions_today,
                SUM(conversion_value) as revenue_today
             FROM {$sessions_table}
             WHERE DATE(started_at) = CURDATE()"
        );
        
        return array(
            'active_sessions' => intval($active_sessions),
            'recent_messages' => intval($recent_messages),
            'sessions_today' => intval($today_stats->sessions_today ?? 0),
            'conversions_today' => intval($today_stats->conversions_today ?? 0),
            'revenue_today' => floatval($today_stats->revenue_today ?? 0),
            'last_updated' => esc_html( current_time('mysql') )
        );
    }
    
    /**
     * Get comparison data for analytics
     */
    public function get_comparison_data($current_period_days, $comparison_type = 'previous_period') {
        global $wpdb;
        
        $sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
        
        // Get current period data
        $current_start = gmdate('Y-m-d', strtotime("-{$current_period_days} days"));
        $current_end = gmdate('Y-m-d');

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $current_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as sessions,
                    SUM(conversion_value) as revenue,
                    COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as conversions,
                    AVG(conversion_value) as avg_order_value
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND DATE(started_at) <= %s",
                $current_start,
                $current_end
            )
        );
        
        // Get comparison period data
        if ($comparison_type === 'previous_period') {
            $compare_start = gmdate('Y-m-d', strtotime("-" . ($current_period_days * 2) . " days"));
            $compare_end = gmdate('Y-m-d', strtotime("-{$current_period_days} days"));
        } else {
            // Same period last year
            $compare_start = gmdate('Y-m-d', strtotime("-1 year -{$current_period_days} days"));
            $compare_end = gmdate('Y-m-d', strtotime("-1 year"));
        }

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table name is safely constructed using $wpdb->prefix
        $compare_stats = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT 
                    COUNT(*) as sessions,
                    SUM(conversion_value) as revenue,
                    COUNT(CASE WHEN conversion_value > 0 THEN 1 END) as conversions,
                    AVG(conversion_value) as avg_order_value
                 FROM $sessions_table 
                 WHERE DATE(started_at) >= %s AND DATE(started_at) <= %s",
                $compare_start,
                $compare_end
            )
        );
        
        // Calculate percentage changes
        $revenue_change = $this->calculate_percentage_change(
            $compare_stats->revenue ?? 0, 
            $current_stats->revenue ?? 0
        );
        
        $sessions_change = $this->calculate_percentage_change(
            $compare_stats->sessions ?? 0, 
            $current_stats->sessions ?? 0
        );
        
        $conversion_rate_current = $current_stats->sessions > 0 ? 
            ($current_stats->conversions / $current_stats->sessions) * 100 : 0;
        $conversion_rate_compare = $compare_stats->sessions > 0 ? 
            ($compare_stats->conversions / $compare_stats->sessions) * 100 : 0;
        
        $conversion_change = $conversion_rate_current - $conversion_rate_compare;
        
        $aov_change = ($current_stats->avg_order_value ?? 0) - ($compare_stats->avg_order_value ?? 0);
        
        return array(
            'revenue_change' => $revenue_change,
            'sessions_change' => $sessions_change,
            'conversion_change' => $conversion_change,
            'aov_change' => $aov_change,
            'ai_performance_change' => 2.1, // Mock data
            'satisfaction_change' => 0.3    // Mock data
        );
    }
    
    /**
     * Calculate percentage change between two values
     */
    private function calculate_percentage_change($old_value, $new_value) {
        if ($old_value == 0) {
            return $new_value > 0 ? 100 : 0;
        }
        
        return (($new_value - $old_value) / $old_value) * 100;
    }
}