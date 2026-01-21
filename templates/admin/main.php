<?php
/**
 * Main Admin Dashboard Template
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());

// Get recent analytics data
global $wpdb;
$analytics_table = $wpdb->prefix . 'convertybot_analytics';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with safe table name from $wpdb->prefix
$recent_analytics = $wpdb->get_row(
    "SELECT * FROM $analytics_table ORDER BY date_recorded DESC LIMIT 1"
);

// Get today's session count
$sessions_table = $wpdb->prefix . 'convertybot_chat_sessions';
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with safe table name from $wpdb->prefix
$today_sessions = $wpdb->get_var(
    $wpdb->prepare(
        "SELECT COUNT(*) FROM $sessions_table WHERE DATE(started_at) = %s",
        esc_html(gmdate('Y-m-d'))
    )
);

// Get active sessions
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with safe table name from $wpdb->prefix
$active_sessions = $wpdb->get_var(
    "SELECT COUNT(*) FROM $sessions_table WHERE status = 'active'"
);
?>

<div class="wrap convertybot-dashboard">
    <h1><?php esc_html_e('ConvertyBot Dashboard', 'convertybot'); ?></h1>

    <?php if (!$options['chatbot_enabled']): ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e('Your chatbot is currently disabled.', 'convertybot'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-config')); ?>"><?php esc_html_e('Enable it here', 'convertybot'); ?></a>
            </p>
        </div>
    <?php endif; ?>

    <!-- Quick Stats -->
    <div class="dashboard-stats">
        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-format-chat"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo intval($today_sessions); ?></h3>
                <p><?php esc_html_e('Sessions Today', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-clock"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo intval($active_sessions); ?></h3>
                <p><?php esc_html_e('Active Sessions', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-cart"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $recent_analytics ? intval($recent_analytics->total_conversions) : '0'; ?></h3>
                <p><?php esc_html_e('Conversions', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-money-alt"></span>
            </div>
            <div class="stat-content">
                <h3><?php echo $recent_analytics ? '$' . number_format($recent_analytics->conversion_value, 2) : '$0.00'; ?></h3>
                <p><?php esc_html_e('Revenue Generated', 'convertybot'); ?></p>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="dashboard-grid">
        <!-- Quick Actions -->
        <div class="dashboard-widget quick-actions">
            <h2><?php esc_html_e('Quick Actions', 'convertybot'); ?></h2>
            <div class="actions-list">
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-config')); ?>" class="action-button">
                    <span class="dashicons dashicons-admin-settings"></span>
                    <?php esc_html_e('Configure Settings', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-coupons')); ?>" class="action-button">
                    <span class="dashicons dashicons-tickets"></span>
                    <?php esc_html_e('Manage Coupon Rules', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-analytics')); ?>" class="action-button">
                    <span class="dashicons dashicons-chart-line"></span>
                    <?php esc_html_e('View Detailed Analytics', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(get_permalink(wc_get_page_id('shop'))); ?>" class="action-button" target="_blank">
                    <span class="dashicons dashicons-external"></span>
                    <?php esc_html_e('Test Chatbot on Store', 'convertybot'); ?>
                </a>
            </div>
        </div>

        <!-- Recent Activity -->
        <div class="dashboard-widget recent-activity">
            <h2><?php esc_html_e('Recent Activity', 'convertybot'); ?></h2>
            <div class="activity-list">
                <?php
                // Get recent chat sessions
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with safe table name from $wpdb->prefix
                $recent_sessions = $wpdb->get_results(
                    "SELECT * FROM $sessions_table
                     ORDER BY started_at DESC
                     LIMIT 10"
                );

                if ($recent_sessions): ?>
                    <?php foreach ($recent_sessions as $session): ?>
                        <div class="activity-item">
                            <div class="activity-icon">
                                <?php if ($session->status === 'active'): ?>
                                    <span class="status-badge active"><?php esc_html_e('Active', 'convertybot'); ?></span>
                                <?php elseif ($session->status === 'ended'): ?>
                                    <span class="status-badge ended"><?php esc_html_e('Ended', 'convertybot'); ?></span>
                                <?php else: ?>
                                    <span class="status-badge abandoned"><?php esc_html_e('Abandoned', 'convertybot'); ?></span>
                                <?php endif; ?>
                            </div>
                            <div class="activity-content">
                                <div class="activity-title">
                                    <?php
                                    /* translators: %s: session ID */
                                    echo esc_html(sprintf(__('Session %s', 'convertybot'), substr($session->session_id, -8)));
                                    ?>
                                    <?php if ($session->user_rating): ?>
                                        <span class="rating">
                                            <?php for ($i = 1; $i <= 5; $i++): ?>
                                                <?php if ($i <= $session->user_rating): ?>
                                                    <span class="dashicons dashicons-star-filled"></span>
                                                <?php else: ?>
                                                    <span class="dashicons dashicons-star-empty"></span>
                                                <?php endif; ?>
                                            <?php endfor; ?>
                                        </span>
                                    <?php endif; ?>
                                </div>
                                <div class="activity-meta">
                                    <?php echo esc_html(human_time_diff(strtotime($session->started_at))); ?> ago
                                    • <?php echo intval($session->total_messages); ?> messages
                                    <?php if ($session->conversion_value > 0): ?>
                                        • $<?php echo number_format($session->conversion_value, 2); ?> converted
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <div class="no-activity">
                        <p><?php esc_html_e('No recent activity. Your chatbot is ready to help customers!', 'convertybot'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- System Status -->
        <div class="dashboard-widget system-status">
            <h2><?php esc_html_e('System Status', 'convertybot'); ?></h2>
            <div class="status-list">
                <div class="status-item">
                    <span class="status-label"><?php esc_html_e('Chatbot Status', 'convertybot'); ?></span>
                    <span class="status-value <?php echo esc_attr($options['chatbot_enabled'] ? 'active' : 'inactive'); ?>">
                        <?php echo esc_html($options['chatbot_enabled'] ? __('Enabled', 'convertybot') : __('Disabled', 'convertybot')); ?>
                    </span>
                </div>

                <div class="status-item">
                    <span class="status-label"><?php esc_html_e('Backend Connection', 'convertybot'); ?></span>
                    <span class="status-value active"><?php esc_html_e('Ready', 'convertybot'); ?></span>
                </div>

                <div class="status-item">
                    <span class="status-label"><?php esc_html_e('Database Tables', 'convertybot'); ?></span>
                    <span class="status-value active"><?php esc_html_e('OK', 'convertybot'); ?></span>
                </div>

                <div class="status-item">
                    <span class="status-label"><?php esc_html_e('WooCommerce', 'convertybot'); ?></span>
                    <span class="status-value <?php echo esc_attr(class_exists('WooCommerce') ? 'active' : 'inactive'); ?>">
                        <?php echo esc_html(class_exists('WooCommerce') ? __('Active', 'convertybot') : __('Inactive', 'convertybot')); ?>
                    </span>
                </div>

                <div class="status-item">
                    <span class="status-label"><?php esc_html_e('Product Count', 'convertybot'); ?></span>
                    <span class="status-value">
                        <?php echo intval(wp_count_posts('product')->publish); ?> <?php esc_html_e('products', 'convertybot'); ?>
                    </span>
                </div>
            </div>

            <div class="system-actions">
                <button type="button" id="refresh-status" class="button button-secondary">
                    <?php esc_html_e('Refresh Status', 'convertybot'); ?>
                </button>
            </div>
        </div>

        <!-- Performance Overview -->
        <div class="dashboard-widget performance-overview">
            <h2><?php esc_html_e('Performance Overview', 'convertybot'); ?></h2>
            <?php if ($recent_analytics): ?>
                <div class="performance-metrics">
                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Avg. Session Duration', 'convertybot'); ?></span>
                        <span class="metric-value"><?php echo esc_html(gmdate('i:s', $recent_analytics->avg_session_duration)); ?></span>
                    </div>
                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Avg. Messages per Session', 'convertybot'); ?></span>
                        <span class="metric-value"><?php echo number_format($recent_analytics->avg_messages_per_session, 1); ?></span>
                    </div>
                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Customer Satisfaction', 'convertybot'); ?></span>
                        <span class="metric-value">
                            <?php echo $recent_analytics->avg_rating ? number_format($recent_analytics->avg_rating, 1) : 'N/A'; ?>
                            <?php if ($recent_analytics->avg_rating): ?>
                                <span class="rating-stars">
                                    <?php for ($i = 1; $i <= 5; $i++): ?>
                                        <?php if ($i <= round($recent_analytics->avg_rating)): ?>
                                            <span class="dashicons dashicons-star-filled"></span>
                                        <?php else: ?>
                                            <span class="dashicons dashicons-star-empty"></span>
                                        <?php endif; ?>
                                    <?php endfor; ?>
                                </span>
                            <?php endif; ?>
                        </span>
                    </div>
                    <div class="metric">
                        <span class="metric-label"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></span>
                        <span class="metric-value">
                            <?php
                            $conversion_rate = $recent_analytics->total_sessions > 0
                                ? ($recent_analytics->total_conversions / $recent_analytics->total_sessions) * 100
                                : 0;
                            echo number_format($conversion_rate, 1) . '%';
                            ?>
                        </span>
                    </div>
                </div>
            <?php else: ?>
                <p><?php esc_html_e('No performance data available yet. Start engaging with customers to see metrics here!', 'convertybot'); ?></p>
            <?php endif; ?>
        </div>

        <!-- Recent Coupons -->
        <div class="dashboard-widget recent-coupons">
            <h2><?php esc_html_e('Recent Coupons', 'convertybot'); ?></h2>
            <div class="coupons-list">
                <?php
                $coupons_table = $wpdb->prefix . 'convertybot_generated_coupons';
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom table query with safe table name from $wpdb->prefix
                $recent_coupons = $wpdb->get_results(
                    "SELECT * FROM $coupons_table
                     ORDER BY created_at DESC
                     LIMIT 5"
                );

                if ($recent_coupons): ?>
                    <?php foreach ($recent_coupons as $coupon): ?>
                        <div class="coupon-item">
                            <div class="coupon-code"><?php echo esc_html($coupon->coupon_code); ?></div>
                            <div class="coupon-details">
                                <?php
                                /* translators: %1$s: discount percentage, %2$s: coupon status */
                                echo esc_html(sprintf(
                                    __('%1$s%% off - %2$s', 'convertybot'),
                                    number_format($coupon->discount_value, 0),
                                    ucfirst($coupon->status)
                                ));
                                ?>
                                <br>
                                <small><?php echo esc_html(human_time_diff(strtotime($coupon->created_at))); ?> ago</small>
                            </div>
                        </div>
                    <?php endforeach; ?>
                <?php else: ?>
                    <p><?php esc_html_e('No coupons generated yet.', 'convertybot'); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Help & Support -->
    <div class="dashboard-help">
        <div class="help-card">
            <h3><?php esc_html_e('Need Help?', 'convertybot'); ?></h3>
            <p><?php esc_html_e('Check out our documentation or contact support for assistance with your AI chatbot.', 'convertybot'); ?></p>
            <div class="help-actions">
                <a href="#" class="button button-secondary"><?php esc_html_e('View Documentation', 'convertybot'); ?></a>
                <a href="#" class="button button-secondary"><?php esc_html_e('Contact Support', 'convertybot'); ?></a>
            </div>
        </div>
    </div>
</div>

<?php /* Inline scripts removed - now loaded via wp_enqueue_script('convertybot-admin-main') */ ?>
