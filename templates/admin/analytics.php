<?php
/**
 * Modern Analytics Dashboard Template
 * Redesigned with professional layout, responsive design, and enhanced features
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Initialize analytics by fetching from backend API (MongoDB)
try {
    $date_range = isset($_GET['range']) ? sanitize_text_field(wp_unslash($_GET['range'])) : '30';
    $comparison_period = isset($_GET['comparison']) ? sanitize_text_field(wp_unslash($_GET['comparison'])) : 'previous_period';

    // Handle date range - can be number of days, 'today', or 'custom'
    $days = 30; // default
    $custom_start = null;
    $custom_end = null;

    if ($date_range === 'today') {
        $days = 1;
    } elseif ($date_range === 'custom') {
        // Custom date range - use start_date and end_date parameters
        $custom_start = isset($_GET['start_date']) ? sanitize_text_field($_GET['start_date']) : null;
        $custom_end = isset($_GET['end_date']) ? sanitize_text_field($_GET['end_date']) : null;

        // Calculate days difference for display purposes
        if ($custom_start && $custom_end) {
            $start_obj = new DateTime($custom_start);
            $end_obj = new DateTime($custom_end);
            $days = $end_obj->diff($start_obj)->days + 1;
        }
    } elseif (is_numeric($date_range)) {
        $days = intval($date_range);
    }

    // Calculate date range for custom date picker display
    if ($custom_start && $custom_end) {
        $start_date = $custom_start;
        $end_date = $custom_end;
    } else {
        $end_date = gmdate('Y-m-d');
        $start_date = gmdate('Y-m-d', strtotime("-{$days} days"));
    }

    // Get plugin instance and API credentials
    $plugin_instance = convertybot();
    $api_url = $plugin_instance ? $plugin_instance->get_api_url() : '';
    $options = $plugin_instance ? $plugin_instance->get_options() : [];
    $api_key = isset($options['api_key']) ? $options['api_key'] : '';
    $shop_id = isset($options['shop_id']) ? $options['shop_id'] : '';

    $dashboard_data = [];
    $analytics_error = null;

    // Fetch analytics data from backend API if configured
    // NOTE: shop_id is NOT required! Backend automatically uses authenticated shopId from API key
    if (!empty($api_url) && !empty($api_key)) {
        // Build API request URL for dashboard
        // Use startDate/endDate for custom range, otherwise use days
        if ($custom_start && $custom_end) {
            $query_params = http_build_query([
                'startDate' => $custom_start,
                'endDate' => $custom_end
            ]);
        } else {
            $query_params = http_build_query([
                'days' => $days
            ]);
        }

        $dashboard_url = $api_url . '/analytics/dashboard?' . $query_params;

        $response = wp_remote_get($dashboard_url, [
            'headers' => [
                'X-API-Key' => $api_key,
                'Content-Type' => 'application/json'
            ],
            'timeout' => 30,
            'sslverify' => false
        ]);

        if (!is_wp_error($response) && wp_remote_retrieve_response_code($response) === 200) {
            $body = wp_remote_retrieve_body($response);
            $api_data = json_decode($body, true);

            if ($api_data && isset($api_data['success']) && $api_data['success'] && isset($api_data['data'])) {
                $data = $api_data['data'];
                $sales = $data['salesMetrics'] ?? [];
                $funnel = $data['conversionFunnel'] ?? [];

                // Map API response to dashboard structure
                $dashboard_data = [
                    'session_stats' => (object)[
                        'total_sessions' => $sales['totalChats'] ?? 0,
                        'total_revenue' => $sales['totalRevenue'] ?? 0,
                        'total_conversions' => $sales['totalConversions'] ?? 0,
                        'conversion_rate' => $sales['conversionRate'] ?? 0,
                        'average_order_value' => $sales['averageOrderValue'] ?? 0,
                        'active_sessions' => 0,
                        'avg_session_duration' => $sales['averageSessionDuration'] ?? 0
                    ],
                    'conversion_funnel' => (object)[
                        'sessions' => isset($funnel[0]) ? $funnel[0]['users'] : 0,
                        'chat_initiated' => isset($funnel[1]) ? $funnel[1]['users'] : 0,
                        'products_viewed' => isset($funnel[2]) ? $funnel[2]['users'] : 0,
                        'add_to_cart' => isset($funnel[3]) ? $funnel[3]['users'] : 0,
                        'purchases' => isset($funnel[4]) ? $funnel[4]['users'] : 0
                    ],
                    'top_products' => array_map(function($p) {
                        return (object)$p;  // Convert arrays to objects
                    }, $data['topProducts'] ?? []),
                    'top_products_raw_count' => count($data['topProducts'] ?? []),
                    'hourly_pattern' => $data['hourlyMetrics'] ?? [],
                    'satisfaction_metrics' => [
                        'average_rating' => $sales['customerSatisfactionScore'] ?? 0,
                        'trend' => $data['satisfactionTrend'] ?? []
                    ],
                    'revenue_trends' => $data['hourlyMetrics'] ?? [], // Use hourly metrics for trends
                    'device_breakdown' => $data['deviceBreakdown'] ?? [
                        'mobile' => ['count' => 0, 'percentage' => 0],
                        'desktop' => ['count' => 0, 'percentage' => 0],
                        'tablet' => ['count' => 0, 'percentage' => 0]
                    ],
                    'geographic_data' => [],
                    'ai_performance' => $data['aiPerformance'] ?? ['accuracy' => 0],
                    'real_time_stats' => []
                ];

                // Extract comparison data from API response
                $api_comparison = $data['comparisonData'] ?? [];
                $comparison_data = [
                    'revenue_change' => $api_comparison['revenue_change'] ?? 0,
                    'sessions_change' => $api_comparison['sessions_change'] ?? 0,
                    'conversion_change' => $api_comparison['conversion_change'] ?? 0,
                    'aov_change' => $api_comparison['aov_change'] ?? 0,
                    'ai_performance_change' => $api_comparison['ai_performance_change'] ?? 0,
                    'satisfaction_change' => $api_comparison['satisfaction_change'] ?? 0
                ];
            } else {
                $analytics_error = 'Failed to parse API response';
                $dashboard_data = convertybot_get_fallback_dashboard_data();
                $comparison_data = convertybot_get_fallback_comparison_data();
            }
        } else {
            $error_message = is_wp_error($response) ? $response->get_error_message() : ('API request failed: ' . wp_remote_retrieve_response_code($response));
            $analytics_error = $error_message;
            $dashboard_data = convertybot_get_fallback_dashboard_data();
            $comparison_data = convertybot_get_fallback_comparison_data();
        }
    } else {
        $analytics_error = 'API not configured (missing API URL or API key)';
        $dashboard_data = convertybot_get_fallback_dashboard_data();
        $comparison_data = convertybot_get_fallback_comparison_data();
    }

} catch (Exception $e) {
    $analytics_error = $e->getMessage();
    $dashboard_data = convertybot_get_fallback_dashboard_data();
    $comparison_data = convertybot_get_fallback_comparison_data();
}

// Helper function for fallback comparison data
function convertybot_get_fallback_comparison_data() {
    return [
        'revenue_change' => 0,
        'sessions_change' => 0,
        'conversion_change' => 0,
        'aov_change' => 0,
        'ai_performance_change' => 0,
        'satisfaction_change' => 0
    ];
}

// Helper function for fallback data
function convertybot_get_fallback_dashboard_data() {
    return [
        'session_stats' => (object)[
            'total_sessions' => 0,
            'total_revenue' => 0,
            'total_conversions' => 0,
            'conversion_rate' => 0,
            'average_order_value' => 0,
            'avg_session_duration' => 0
        ],
        'conversion_funnel' => (object)[
            'sessions' => 0,
            'chat_initiated' => 0,
            'products_viewed' => 0,
            'add_to_cart' => 0,
            'purchases' => 0
        ],
        'top_products' => [],
        'hourly_pattern' => [],
        'satisfaction_metrics' => ['average_rating' => 0, 'trend' => []],
        'revenue_trends' => [],
        'device_breakdown' => [
            'mobile' => ['count' => 0, 'percentage' => 0],
            'desktop' => ['count' => 0, 'percentage' => 0],
            'tablet' => ['count' => 0, 'percentage' => 0]
        ],
        'geographic_data' => [],
        'ai_performance' => ['accuracy' => 0],
        'real_time_stats' => []
    ];
}
?>

<div class="wrap convertybot-analytics-redesigned" id="analytics-dashboard">
    <?php if ($analytics_error): ?>
        <?php
        // Check error type
        $is_subscription_expired = strpos($analytics_error, '403') !== false;
        $is_no_data = strpos($analytics_error, '400') !== false || strpos($analytics_error, 'Validation') !== false;
        ?>
        <?php if ($is_subscription_expired): ?>
            <!-- Subscription expired - show upgrade message -->
            <div class="notice notice-error" style="border-left: 4px solid #d63638; padding: 15px; background: #fff;">
                <div style="display: flex; align-items: center; gap: 15px;">
                    <span class="dashicons dashicons-lock" style="font-size: 32px; color: #d63638;"></span>
                    <div style="flex: 1;">
                        <h3 style="margin: 0 0 8px 0; font-size: 16px; color: #d63638;">
                            <?php esc_html_e('Analytics Unavailable - Subscription Expired', 'convertybot'); ?>
                        </h3>
                        <p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">
                            <?php esc_html_e('Your subscription has expired. Upgrade now to access analytics, conversation history, and all premium features.', 'convertybot'); ?>
                        </p>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary" style="background: #d63638; border-color: #d63638; text-decoration: none;">
                            <?php esc_html_e('View Plans & Upgrade', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php elseif ($is_no_data): ?>
            <!-- No data for selected period -->
            <div class="notice notice-info is-dismissible" style="border-left: 4px solid #72aee6;">
                <p><strong><?php esc_html_e('No Data Available for Selected Period', 'convertybot'); ?></strong></p>
                <p><?php esc_html_e('There is no analytics data for the selected date range. This could be because:', 'convertybot'); ?></p>
                <ul style="margin-left: 20px; list-style-type: disc;">
                    <li><?php esc_html_e('ConvertyBot was not installed during that period', 'convertybot'); ?></li>
                    <li><?php esc_html_e('No customer interactions occurred in that timeframe', 'convertybot'); ?></li>
                </ul>
                <p><?php esc_html_e('Try selecting a more recent date range.', 'convertybot'); ?></p>
            </div>
        <?php else: ?>
            <!-- Other API errors - show technical details -->
            <div class="notice notice-warning is-dismissible">
                <p><strong><?php esc_html_e('Analytics Temporarily Unavailable', 'convertybot'); ?></strong></p>
                <p><?php esc_html_e('Unable to load analytics data. This may be temporary. Please try refreshing the page.', 'convertybot'); ?></p>
                <?php if (current_user_can('manage_options')): ?>
                    <details style="margin-top: 10px;">
                        <summary style="cursor: pointer; color: #2271b1;"><?php esc_html_e('Technical Details (for administrators)', 'convertybot'); ?></summary>
                        <p style="font-family: monospace; font-size: 12px; background: #f0f0f1; padding: 10px; margin-top: 10px;">
                            <?php echo esc_html($analytics_error); ?>
                        </p>
                    </details>
                <?php endif; ?>
            </div>
        <?php endif; ?>
    <?php endif; ?>
    
    <!-- Modern Dashboard Header -->
    <div class="analytics-header-modern">
        <div class="header-title-section">
            <div class="title-icon">
                <span class="dashicons dashicons-chart-line"></span>
            </div>
            <div class="title-content">
                <h1 class="dashboard-title"><?php esc_html_e('ConvertyBot Analytics', 'convertybot'); ?></h1>
                <p class="dashboard-subtitle"><?php esc_html_e('Comprehensive insights into your AI-powered sales performance', 'convertybot'); ?></p>
            </div>
        </div>
        
        <div class="header-controls-section">
            <!-- Advanced Date Range Picker -->
            <div class="date-controls">
                <div class="date-range-wrapper">
                    <label for="date-range-select"><?php esc_html_e('Period:', 'convertybot'); ?></label>
                    <select id="date-range-select" name="range" class="modern-select">
                        <option value="today" <?php selected($date_range, 'today'); ?>><?php esc_html_e('Today', 'convertybot'); ?></option>
                        <option value="7" <?php selected($date_range, '7'); ?>><?php esc_html_e('Last 7 days', 'convertybot'); ?></option>
                        <option value="30" <?php selected($date_range, '30'); ?>><?php esc_html_e('Last 30 days', 'convertybot'); ?></option>
                        <option value="90" <?php selected($date_range, '90'); ?>><?php esc_html_e('Last 90 days', 'convertybot'); ?></option>
                        <option value="365" <?php selected($date_range, '365'); ?>><?php esc_html_e('Last year', 'convertybot'); ?></option>
                        <option value="custom"><?php esc_html_e('Custom Range', 'convertybot'); ?></option>
                    </select>
                </div>
                
                <div class="comparison-wrapper">
                    <label for="comparison-select"><?php esc_html_e('Compare with:', 'convertybot'); ?></label>
                    <select id="comparison-select" name="comparison" class="modern-select">
                        <option value="previous_period" <?php selected($comparison_period, 'previous_period'); ?>><?php esc_html_e('Previous Period', 'convertybot'); ?></option>
                        <option value="last_year" <?php selected($comparison_period, 'last_year'); ?>><?php esc_html_e('Same Period Last Year', 'convertybot'); ?></option>
                    </select>
                </div>
                
                <!-- Custom Date Range Picker (Hidden by default) -->
                <div class="custom-date-range" id="custom-date-range" style="display: none;">
                    <input type="date" id="start-date" name="start_date" value="<?php echo esc_attr($start_date); ?>">
                    <span class="date-separator"><?php esc_html_e('to', 'convertybot'); ?></span>
                    <input type="date" id="end-date" name="end_date" value="<?php echo esc_attr($end_date); ?>">
                    <button type="button" id="apply-custom-range" class="button button-primary">
                        <?php esc_html_e('Apply', 'convertybot'); ?>
                    </button>
                </div>
            </div>
            
            <!-- Action Buttons -->
            <div class="header-actions">
                <button id="refresh-analytics" class="action-button refresh-btn" title="<?php echo esc_attr__('Refresh Data', 'convertybot'); ?>">
                    <span class="dashicons dashicons-update"></span>
                    <span class="btn-text"><?php esc_html_e('Refresh', 'convertybot'); ?></span>
                </button>
                <button id="export-analytics" class="action-button export-btn" title="<?php echo esc_attr__('Export Report', 'convertybot'); ?>">
                    <span class="dashicons dashicons-download"></span>
                    <span class="btn-text"><?php esc_html_e('Export', 'convertybot'); ?></span>
                </button>
                <button id="fullscreen-toggle" class="action-button fullscreen-btn" title="<?php echo esc_attr__('Toggle Fullscreen', 'convertybot'); ?>">
                    <span class="dashicons dashicons-fullscreen-alt"></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Real-time Status Bar -->
    <div class="real-time-status" id="real-time-status">
        <div class="status-indicator">
            <span class="status-dot active"></span>
            <span class="status-text"><?php esc_html_e('Live Updates Active', 'convertybot'); ?></span>
        </div>
        <div class="last-update">
            <span class="update-icon dashicons dashicons-clock"></span>
            <span><?php esc_html_e('Last updated:', 'convertybot'); ?> </span>
            <span id="last-update-time"><?php echo esc_html( current_time('H:i:s') ); ?></span>
        </div>
        <div class="connection-status">
            <span id="connection-indicator" class="connected"><?php esc_html_e('Connected', 'convertybot'); ?></span>
        </div>
    </div>
    
    <!-- Enhanced Key Metrics Grid -->
    <div class="metrics-section">
        <div class="section-header">
            <h2 class="section-title">
                <span class="dashicons dashicons-chart-bar"></span>
                <?php esc_html_e('Key Performance Indicators', 'convertybot'); ?>
            </h2>
            <div class="section-controls">
                <button class="view-toggle active" data-view="cards"><?php esc_html_e('Cards', 'convertybot'); ?></button>
                <button class="view-toggle" data-view="compact"><?php esc_html_e('Compact', 'convertybot'); ?></button>
            </div>
        </div>
        
        <div class="metrics-grid" id="metrics-container">
            <!-- Revenue Card -->
            <div class="metric-card revenue-card" data-metric="revenue">
                <div class="card-header">
                    <div class="metric-icon revenue-icon">
                        <span class="dashicons dashicons-money-alt"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value">$<?php echo esc_html( number_format($dashboard_data['session_stats']->total_revenue ?? 0, 2) ); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Total Revenue', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php 
                        $revenue_change = $comparison_data['revenue_change'] ?? 0;
                        $change_class = $revenue_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $revenue_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($revenue_change), 1) ); ?>%</span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="mini-chart">
                        <canvas id="revenue-trend-mini" width="100" height="30"></canvas>
                    </div>
                </div>
            </div>

            <!-- AI Conversations Card -->
            <div class="metric-card conversations-card" data-metric="conversations">
                <div class="card-header">
                    <div class="metric-icon conversations-icon">
                        <span class="dashicons dashicons-format-chat"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value"><?php echo esc_html( number_format($dashboard_data['session_stats']->total_sessions ?? 0) ); ?></h3>
                        <p class="metric-label"><?php esc_html_e('AI Conversations', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php
                        $sessions_change = $comparison_data['sessions_change'] ?? 0;
                        $change_class = $sessions_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $sessions_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($sessions_change), 1) ); ?>%</span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="mini-chart">
                        <canvas id="conversations-trend-mini" width="100" height="30"></canvas>
                    </div>
                </div>
            </div>

            <!-- Conversion Rate Card -->
            <div class="metric-card conversion-card" data-metric="conversion">
                <div class="card-header">
                    <div class="metric-icon conversion-icon">
                        <span class="dashicons dashicons-cart"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value"><?php echo esc_html( number_format($dashboard_data['session_stats']->conversion_rate ?? 0, 1) ); ?>%</h3>
                        <p class="metric-label"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php
                        $conversion_change = $comparison_data['conversion_change'] ?? 0;
                        $change_class = $conversion_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $conversion_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($conversion_change), 1) ); ?>%</span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="conversion-gauge">
                        <div class="gauge-container">
                            <div class="gauge-fill" style="width: <?php echo esc_attr( intval( min($dashboard_data['session_stats']->conversion_rate ?? 0, 100) ) ); ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Average Order Value Card -->
            <div class="metric-card aov-card" data-metric="aov">
                <div class="card-header">
                    <div class="metric-icon aov-icon">
                        <span class="dashicons dashicons-tag"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value">$<?php echo esc_html( number_format($dashboard_data['session_stats']->average_order_value ?? 0, 2) ); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Average Order Value', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php
                        $aov_change = $comparison_data['aov_change'] ?? 0;
                        $change_class = $aov_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $aov_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($aov_change), 1) ); ?>%</span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="mini-chart">
                        <canvas id="aov-trend-mini" width="100" height="30"></canvas>
                    </div>
                </div>
            </div>

            <!-- Customer Satisfaction Card -->
            <div class="metric-card satisfaction-card" data-metric="satisfaction">
                <div class="card-header">
                    <div class="metric-icon satisfaction-icon">
                        <span class="dashicons dashicons-star-filled"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value"><?php echo esc_html( number_format($dashboard_data['satisfaction_metrics']['average_rating'] ?? 4.5, 1) ); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Customer Satisfaction', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php
                        $satisfaction_change = $comparison_data['satisfaction_change'] ?? 0;
                        $change_class = $satisfaction_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $satisfaction_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($satisfaction_change), 2) ); ?></span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="star-rating">
                        <?php
                        $rating = $dashboard_data['satisfaction_metrics']['average_rating'] ?? 4.5;
                        for ($i = 1; $i <= 5; $i++):
                            $star_class = $i <= $rating ? 'star-filled' : 'star-empty';
                            /* translators: %1$d: star number (1-5), %2$s: pluralized "star" or "stars" */
                            $star_title = sprintf( esc_attr__( '%1$d star%2$s', 'convertybot' ), $i, ( 1 === $i ? '' : 's' ) );
                        ?>
                            <span class="star dashicons dashicons-<?php echo esc_attr($star_class); ?>" title="<?php echo esc_attr( $star_title ); ?>" aria-label="<?php echo esc_attr( $star_title ); ?>"></span>
                        <?php endfor; ?>
                    </div>
                </div>
            </div>

            <!-- AI Performance Card -->
            <div class="metric-card ai-performance-card" data-metric="ai_performance">
                <div class="card-header">
                    <div class="metric-icon ai-icon">
                        <span class="dashicons dashicons-superhero"></span>
                    </div>
                    <div class="card-menu">
                        <button class="menu-trigger" aria-label="<?php echo esc_attr__('More options', 'convertybot'); ?>">
                            <span class="dashicons dashicons-ellipsis"></span>
                        </button>
                    </div>
                </div>
                <div class="card-content">
                    <div class="metric-value-section">
                        <h3 class="metric-value"><?php echo esc_html( number_format($dashboard_data['ai_performance']['accuracy'] ?? 87.5, 1) ); ?>%</h3>
                        <p class="metric-label"><?php esc_html_e('AI Accuracy Score', 'convertybot'); ?></p>
                    </div>
                    <div class="metric-change-section">
                        <?php
                        $ai_change = $comparison_data['ai_performance_change'] ?? 2.1;
                        $change_class = $ai_change >= 0 ? 'positive' : 'negative';
                        $change_icon = $ai_change >= 0 ? 'arrow-up-alt' : 'arrow-down-alt';
                        ?>
                        <div class="metric-change <?php echo esc_attr($change_class); ?>">
                            <span class="change-icon dashicons dashicons-<?php echo esc_attr($change_icon); ?>"></span>
                            <span class="change-value"><?php echo esc_html( number_format(abs($ai_change), 1) ); ?>%</span>
                            <span class="change-period"><?php esc_html_e('vs previous period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-footer">
                    <div class="performance-indicator">
                        <div class="indicator-bar">
                            <div class="indicator-fill" style="width: <?php echo esc_attr($dashboard_data['ai_performance']['accuracy'] ?? 87.5); ?>%"></div>
                        </div>
                        <div class="indicator-labels">
                            <span class="indicator-min">0%</span>
                            <span class="indicator-max">100%</span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Enhanced Charts Section -->
    <div class="charts-section">
        <div class="section-header">
            <h2 class="section-title">
                <span class="dashicons dashicons-chart-area"></span>
                <?php esc_html_e('Performance Analytics', 'convertybot'); ?>
            </h2>
            <div class="section-controls">
                <div class="chart-view-controls">
                    <button class="chart-control" data-timeframe="daily"><?php esc_html_e('Daily', 'convertybot'); ?></button>
                    <button class="chart-control active" data-timeframe="weekly"><?php esc_html_e('Weekly', 'convertybot'); ?></button>
                    <button class="chart-control" data-timeframe="monthly"><?php esc_html_e('Monthly', 'convertybot'); ?></button>
                </div>
                <div class="chart-actions">
                    <button class="chart-fullscreen" title="<?php echo esc_attr__('Fullscreen Charts', 'convertybot'); ?>">
                        <span class="dashicons dashicons-fullscreen-alt"></span>
                    </button>
                    <button class="chart-export" title="<?php echo esc_attr__('Export Charts', 'convertybot'); ?>">
                        <span class="dashicons dashicons-download"></span>
                    </button>
                </div>
            </div>
        </div>

        <div class="charts-grid">
            <!-- Main Revenue Trend Chart -->
            <div class="chart-container large-chart">
                <div class="chart-header">
                    <div class="chart-title-section">
                        <h3><?php esc_html_e('Performance Trends', 'convertybot'); ?></h3>
                        <p class="chart-subtitle"><?php esc_html_e('Track sessions, revenue, and conversion rates over time', 'convertybot'); ?></p>
                    </div>
                    <div class="chart-controls">
                        <div class="metric-selector">
                            <select id="revenue-chart-metric" class="chart-metric-select">
                                <option value="sessions" selected><?php esc_html_e('Sessions', 'convertybot'); ?></option>
                                <option value="conversions"><?php esc_html_e('Conversions', 'convertybot'); ?></option>
                                <option value="revenue"><?php esc_html_e('Revenue', 'convertybot'); ?></option>
                                <option value="aov"><?php esc_html_e('Average Order Value', 'convertybot'); ?></option>
                            </select>
                        </div>
                        <div class="chart-legend">
                            <div class="legend-item">
                                <span class="legend-color revenue-color"></span>
                                <span class="legend-label"><?php esc_html_e('Revenue', 'convertybot'); ?></span>
                            </div>
                            <div class="legend-item">
                                <span class="legend-color conversion-color"></span>
                                <span class="legend-label"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="chart-content revenue-chart-wrapper" style="height: 320px !important; max-height: 320px !important;">
                    <div class="chart-loading" id="revenue-chart-loading">
                        <div class="spinner"></div>
                        <p><?php esc_html_e('Loading chart data...', 'convertybot'); ?></p>
                    </div>
                    <canvas id="revenueChart"></canvas>
                </div>
                <div class="chart-footer">
                    <div class="chart-insights">
                        <div class="insight-item">
                            <span class="insight-icon dashicons dashicons-arrow-up-alt2"></span>
                            <span class="insight-text"><?php esc_html_e('Revenue increased by 23% this period', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Conversion Funnel Chart -->
            <div class="chart-container medium-chart">
                <div class="chart-header">
                    <div class="chart-title-section">
                        <h3><?php esc_html_e('Conversion Funnel Analysis', 'convertybot'); ?></h3>
                        <p class="chart-subtitle"><?php esc_html_e('Visualize customer journey drop-off points', 'convertybot'); ?></p>
                    </div>
                    <div class="chart-controls">
                        <button class="chart-settings" title="<?php echo esc_attr__('Funnel Settings', 'convertybot'); ?>">
                            <span class="dashicons dashicons-admin-settings"></span>
                        </button>
                    </div>
                </div>
                <div class="chart-content">
                    <div class="funnel-visualization">
                        <canvas id="funnelChart" width="400" height="300"></canvas>
                    </div>
                    <div class="funnel-stats">
                        <?php
                        $funnel_data = $dashboard_data['conversion_funnel'];
                        $funnel_steps = [
                            'sessions' => ['label' => esc_html__('Visitors', 'convertybot'), 'icon' => 'visibility'],
                            'chat_initiated' => ['label' => esc_html__('Chat Started', 'convertybot'), 'icon' => 'format-chat'],
                            'products_viewed' => ['label' => esc_html__('Products Viewed', 'convertybot'), 'icon' => 'visibility'],
                            'add_to_cart' => ['label' => esc_html__('Added to Cart', 'convertybot'), 'icon' => 'cart'],
                            'purchases' => ['label' => esc_html__('Purchases', 'convertybot'), 'icon' => 'money-alt']
                        ];
                        
                        $total = max($funnel_data->sessions ?? 1, 1);
                        foreach ($funnel_steps as $key => $step):
                            $count = $funnel_data->{$key} ?? 0;
                            $percentage = ($count / $total) * 100;
                            $previous_count = isset($prev_key) ? ($funnel_data->{$prev_key} ?? 0) : $count;
                            $drop_off = $previous_count > 0 ? (($previous_count - $count) / $previous_count) * 100 : 0;
                        ?>
                        <div class="funnel-step-stat">
                            <div class="step-header">
                                <span class="step-icon dashicons dashicons-<?php echo esc_attr($step['icon']); ?>"></span>
                                <span class="step-label"><?php echo esc_html($step['label']); ?></span>
                            </div>
                            <div class="step-metrics">
                                <div class="step-count"><?php echo esc_html( number_format($count) ); ?></div>
                                <div class="step-percentage"><?php echo esc_html( number_format($percentage, 1) ); ?>%</div>
                                <?php if (isset($prev_key) && $drop_off > 0): ?>
                                <div class="step-dropoff"><?php echo esc_html( number_format($drop_off, 1) ); ?>% drop</div>
                                <?php endif; ?>
                            </div>
                            <div class="step-progress-bar">
                                <div class="progress-fill" style="width: <?php echo esc_attr($percentage); ?>%"></div>
                            </div>
                        </div>
                        <?php 
                            $prev_key = $key;
                        endforeach; 
                        ?>
                    </div>
                </div>
            </div>

            <!-- AI Performance Chart -->
            <div class="chart-container large-chart">
                <div class="chart-header">
                    <div class="chart-title-section">
                        <h3><?php esc_html_e('AI Chatbot Performance', 'convertybot'); ?></h3>
                        <p class="chart-subtitle"><?php esc_html_e('Monitor AI accuracy and response quality', 'convertybot'); ?></p>
                    </div>
                    <div class="chart-controls">
                        <div class="performance-indicator">
                            <span class="performance-status good"><?php esc_html_e('Performing Well', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
                <div class="chart-content">
                    <div class="ai-metrics-visual">
                        <?php
                        $ai_perf = $dashboard_data['ai_performance'] ?? [];
                        $ai_accuracy = $ai_perf['accuracy'] ?? 0;
                        $ai_response_time = isset($ai_perf['avgResponseTime']) ? ($ai_perf['avgResponseTime'] / 1000) : 0; // Convert ms to seconds
                        $ai_avg_messages = $ai_perf['messagesPerSession'] ?? 0;
                        $satisfaction_rating = $dashboard_data['satisfaction_metrics']['average_rating'] ?? 0;
                        ?>
                        <div class="metric-gauge-container">
                            <div class="gauge-chart" data-value="<?php echo esc_attr($ai_accuracy); ?>">
                                <canvas id="aiAccuracyGauge" width="200" height="200"></canvas>
                                <div class="gauge-center">
                                    <div class="gauge-value"><?php echo esc_html( number_format($ai_accuracy, 0) ); ?>%</div>
                                    <div class="gauge-label"><?php esc_html_e('Accuracy', 'convertybot'); ?></div>
                                </div>
                            </div>
                        </div>
                        <div class="ai-performance-stats">
                            <div class="performance-stat">
                                <div class="stat-icon">
                                    <span class="dashicons dashicons-clock"></span>
                                </div>
                                <div class="stat-content">
                                    <div class="stat-value"><?php echo esc_html( number_format($ai_response_time, 1) ); ?>s</div>
                                    <div class="stat-label"><?php esc_html_e('Avg Response Time', 'convertybot'); ?></div>
                                </div>
                            </div>
                            <div class="performance-stat">
                                <div class="stat-icon">
                                    <span class="dashicons dashicons-format-chat"></span>
                                </div>
                                <div class="stat-content">
                                    <?php
                                    // Session duration is returned in minutes from the backend
                                    $duration_raw = $dashboard_data['session_stats']->avg_session_duration ?? 0;

                                    // Handle unreasonable values - likely unit conversion issues
                                    // Typical chat sessions are 2-30 minutes, so > 60 is suspicious
                                    if ($duration_raw > 1000) {
                                        // Likely in milliseconds, convert to minutes
                                        $duration_min = $duration_raw / 60000;
                                    } elseif ($duration_raw > 60) {
                                        // Likely in seconds, convert to minutes
                                        $duration_min = $duration_raw / 60;
                                    } else {
                                        $duration_min = $duration_raw;
                                    }

                                    // Cap at reasonable value (2 hours max)
                                    $duration_min = min($duration_min, 120);

                                    // Format duration: if >= 60 min, show as hours
                                    if ($duration_min >= 60) {
                                        $hours = floor($duration_min / 60);
                                        $mins = round($duration_min % 60);
                                        $duration_display = $hours . 'h ' . $mins . 'm';
                                    } else {
                                        $duration_display = number_format($duration_min, 1) . 'm';
                                    }
                                    ?>
                                    <div class="stat-value"><?php echo esc_html($duration_display); ?></div>
                                    <div class="stat-label"><?php esc_html_e('Avg Session Duration', 'convertybot'); ?></div>
                                </div>
                            </div>
                            <div class="performance-stat">
                                <div class="stat-icon">
                                    <span class="dashicons dashicons-thumbs-up"></span>
                                </div>
                                <div class="stat-content">
                                    <div class="stat-value"><?php echo esc_html( number_format($satisfaction_rating, 1) ); ?></div>
                                    <div class="stat-label"><?php esc_html_e('Customer Rating', 'convertybot'); ?></div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Device & Channel Breakdown -->
            <div class="chart-container medium-chart">
                <div class="chart-header">
                    <div class="chart-title-section">
                        <h3><?php esc_html_e('Traffic Sources & Devices', 'convertybot'); ?></h3>
                        <p class="chart-subtitle"><?php esc_html_e('Understanding your audience demographics', 'convertybot'); ?></p>
                    </div>
                </div>
                <div class="chart-content">
                    <div class="device-breakdown">
                        <div class="breakdown-chart">
                            <canvas id="deviceChart" width="300" height="300"></canvas>
                        </div>
                        <div class="breakdown-stats">
                            <?php
                            $device_data = $dashboard_data['device_breakdown'] ?? [
                                'mobile' => ['count' => 1250, 'percentage' => 62],
                                'desktop' => ['count' => 650, 'percentage' => 32],
                                'tablet' => ['count' => 120, 'percentage' => 6]
                            ];
                            ?>
                            <div class="device-stat">
                                <div class="device-icon">
                                    <span class="dashicons dashicons-smartphone"></span>
                                </div>
                                <div class="device-info">
                                    <div class="device-label"><?php esc_html_e('Mobile', 'convertybot'); ?></div>
                                    <div class="device-value"><?php echo esc_html($device_data['mobile']['percentage']); ?>%</div>
                                    <div class="device-count"><?php echo esc_html( number_format($device_data['mobile']['count']) ); ?> sessions</div>
                                </div>
                            </div>
                            <div class="device-stat">
                                <div class="device-icon">
                                    <span class="dashicons dashicons-desktop"></span>
                                </div>
                                <div class="device-info">
                                    <div class="device-label"><?php esc_html_e('Desktop', 'convertybot'); ?></div>
                                    <div class="device-value"><?php echo esc_html($device_data['desktop']['percentage']); ?>%</div>
                                    <div class="device-count"><?php echo esc_html( number_format($device_data['desktop']['count']) ); ?> sessions</div>
                                </div>
                            </div>
                            <div class="device-stat">
                                <div class="device-icon">
                                    <span class="dashicons dashicons-tablet"></span>
                                </div>
                                <div class="device-info">
                                    <div class="device-label"><?php esc_html_e('Tablet', 'convertybot'); ?></div>
                                    <div class="device-value"><?php echo esc_html($device_data['tablet']['percentage']); ?>%</div>
                                    <div class="device-count"><?php echo esc_html( number_format($device_data['tablet']['count']) ); ?> sessions</div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Hourly Activity Heatmap -->
            <div class="chart-container large-chart">
                <div class="chart-header">
                    <div class="chart-title-section">
                        <h3><?php esc_html_e('Activity Heatmap', 'convertybot'); ?></h3>
                        <p class="chart-subtitle"><?php esc_html_e('Discover peak engagement times and patterns', 'convertybot'); ?></p>
                    </div>
                    <div class="chart-controls">
                        <div class="heatmap-controls">
                            <button class="heatmap-view active" data-view="hourly"><?php esc_html_e('Hourly', 'convertybot'); ?></button>
                            <button class="heatmap-view" data-view="daily"><?php esc_html_e('Daily', 'convertybot'); ?></button>
                            <button class="heatmap-view" data-view="weekly"><?php esc_html_e('Weekly', 'convertybot'); ?></button>
                        </div>
                    </div>
                </div>
                <div class="chart-content">
                    <div class="activity-heatmap">
                        <canvas id="activityHeatmap" width="800" height="300"></canvas>
                    </div>
                    <div class="heatmap-legend">
                        <div class="legend-title"><?php esc_html_e('Activity Level', 'convertybot'); ?></div>
                        <div class="legend-scale">
                            <span class="scale-label"><?php esc_html_e('Low', 'convertybot'); ?></span>
                            <div class="scale-gradient">
                                <span class="gradient-step" style="background: #eef7ff;"></span>
                                <span class="gradient-step" style="background: #d1e7ff;"></span>
                                <span class="gradient-step" style="background: #b3d7ff;"></span>
                                <span class="gradient-step" style="background: #80c7ff;"></span>
                                <span class="gradient-step" style="background: #4db7ff;"></span>
                                <span class="gradient-step" style="background: #007cba;"></span>
                            </div>
                            <span class="scale-label"><?php esc_html_e('High', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Enhanced Data Tables Section -->
    <div class="data-tables-section">
        <div class="section-header">
            <h2 class="section-title">
                <span class="dashicons dashicons-list-view"></span>
                <?php esc_html_e('Detailed Analytics', 'convertybot'); ?>
            </h2>
            <div class="section-controls">
                <div class="table-search">
                    <input type="search" id="table-search" placeholder="<?php echo esc_attr__('Search data...', 'convertybot'); ?>" class="search-input">
                    <button class="search-btn" type="button">
                        <span class="dashicons dashicons-search"></span>
                    </button>
                </div>
                <div class="table-actions">
                    <button class="table-export-btn" title="<?php echo esc_attr__('Export Table Data', 'convertybot'); ?>">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Export', 'convertybot'); ?>
                    </button>
                    <button class="table-settings-btn" title="<?php echo esc_attr__('Table Settings', 'convertybot'); ?>">
                        <span class="dashicons dashicons-admin-settings"></span>
                    </button>
                </div>
            </div>
        </div>

        <div class="tables-container">
            <!-- Enhanced Top Products Table -->
            <div class="table-container enhanced-table">
                <div class="table-header">
                    <div class="table-title-section">
                        <h3><?php esc_html_e('Top Performing Products', 'convertybot'); ?></h3>
                        <p class="table-subtitle"><?php esc_html_e('Products with highest conversion rates and revenue generation', 'convertybot'); ?></p>
                    </div>
                    <div class="table-controls">
                        <div class="table-filters">
                            <select id="product-category-filter" class="filter-select">
                                <option value="all"><?php esc_html_e('All Categories', 'convertybot'); ?></option>
                                <option value="electronics"><?php esc_html_e('Electronics', 'convertybot'); ?></option>
                                <option value="clothing"><?php esc_html_e('Clothing', 'convertybot'); ?></option>
                                <option value="home"><?php esc_html_e('Home & Garden', 'convertybot'); ?></option>
                            </select>
                        </div>
                        <button class="view-all-btn" data-table="products"><?php esc_html_e('View All', 'convertybot'); ?></button>
                        <button class="export-all-btn" id="export-all-products" title="<?php echo esc_attr__('Export All Products', 'convertybot'); ?>">
                            <span class="dashicons dashicons-download"></span>
                            <?php esc_html_e('Export All', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
                <div class="table-content">
                    <div class="table-wrapper">
                        <?php if (!empty($dashboard_data['top_products'])): ?>
                        <table class="analytics-data-table" id="products-table">
                            <thead>
                                <tr>
                                    <th class="sortable" data-sort="product">
                                        <span class="column-header">
                                            <span class="column-title"><?php esc_html_e('Product', 'convertybot'); ?></span>
                                            <span class="sort-icon dashicons dashicons-sort"></span>
                                        </span>
                                    </th>
                                    <th class="sortable numeric" data-sort="revenue">
                                        <span class="column-header">
                                            <span class="column-title"><?php esc_html_e('Revenue', 'convertybot'); ?></span>
                                            <span class="sort-icon dashicons dashicons-sort"></span>
                                        </span>
                                    </th>
                                    <th class="sortable numeric" data-sort="sessions">
                                        <span class="column-header">
                                            <span class="column-title"><?php esc_html_e('Sessions', 'convertybot'); ?></span>
                                            <span class="sort-icon dashicons dashicons-sort"></span>
                                        </span>
                                    </th>
                                    <th class="sortable numeric" data-sort="conversion_rate">
                                        <span class="column-header">
                                            <span class="column-title"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></span>
                                            <span class="sort-icon dashicons dashicons-sort"></span>
                                        </span>
                                    </th>
                                    <th class="sortable numeric" data-sort="avg_time">
                                        <span class="column-header">
                                            <span class="column-title"><?php esc_html_e('Avg Time', 'convertybot'); ?></span>
                                            <span class="sort-icon dashicons dashicons-sort"></span>
                                        </span>
                                    </th>
                                    <th class="actions-column"><?php esc_html_e('Actions', 'convertybot'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($dashboard_data['top_products'] as $index => $product): ?>
                                <tr class="product-row" data-product-id="<?php echo esc_attr($product->product_id); ?>">
                                    <td class="product-cell">
                                        <div class="product-info-enhanced">
                                            <div class="product-rank">#<?php echo esc_html($index + 1); ?></div>
                                            <?php if (!empty($product->product_image)): ?>
                                                <div class="product-image">
                                                    <img src="<?php echo esc_url($product->product_image); ?>" alt="<?php echo esc_attr($product->product_name); ?>" class="product-thumb">
                                                </div>
                                            <?php endif; ?>
                                            <div class="product-details">
                                                <div class="product-name"><?php echo esc_html($product->product_name ?? 'Product #' . $product->product_id); ?></div>
                                                <div class="product-meta">
                                                    <span class="product-id">ID: <?php echo esc_html($product->product_id); ?></span>
                                                    <?php if (!empty($product->category)): ?>
                                                    <span class="product-category"><?php echo esc_html($product->category); ?></span>
                                                    <?php endif; ?>
                                                </div>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="revenue-cell">
                                        <div class="metric-value-large">$<?php echo esc_html( number_format($product->revenue ?? 0, 2) ); ?></div>
                                        <div class="metric-trend">
                                            <span class="trend-indicator <?php echo esc_attr(($product->revenue_change ?? 0) >= 0 ? 'positive' : 'negative'); ?>">
                                                <span class="dashicons dashicons-<?php echo esc_attr(($product->revenue_change ?? 0) >= 0 ? 'arrow-up-alt' : 'arrow-down-alt'); ?>"></span>
                                                <?php echo esc_html( number_format(abs($product->revenue_change ?? 0), 1) ); ?>%
                                            </span>
                                        </div>
                                    </td>
                                    <td class="sessions-cell">
                                        <div class="metric-value"><?php echo esc_html( number_format($product->sessions ?? 0) ); ?></div>
                                        <div class="metric-bar">
                                            <?php
                                            $sessions_values = array_map(function($p) { return $p->sessions ?? 0; }, $dashboard_data['top_products']);
                                            $max_sessions = !empty($sessions_values) ? max($sessions_values) : 1;
                                            $width = $max_sessions > 0 ? min(($product->sessions / $max_sessions) * 100, 100) : 0;
                                            ?>
                                            <div class="bar-fill" style="width: <?php echo esc_attr($width); ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="conversion-rate-cell">
                                        <div class="conversion-rate-badge <?php echo esc_attr($product->conversion_rate > 5 ? 'high' : ($product->conversion_rate > 2 ? 'medium' : 'low')); ?>">
                                            <?php echo esc_html( number_format($product->conversion_rate ?? 0, 1) ); ?>%
                                        </div>
                                        <div class="conversion-gauge">
                                            <div class="gauge-fill" style="width: <?php echo esc_attr( intval( min($product->conversion_rate ?? 0, 100) ) ); ?>%"></div>
                                        </div>
                                    </td>
                                    <td class="time-cell">
                                        <div class="time-value"><?php echo esc_html( gmdate('i:s', $product->avg_time_spent ?? 0) ); ?></div>
                                        <div class="time-label"><?php esc_html_e('minutes', 'convertybot'); ?></div>
                                    </td>
                                    <td class="actions-cell">
                                        <div class="action-buttons">
                                            <button class="action-btn view-details" data-product="<?php echo esc_attr($product->product_id); ?>" title="<?php echo esc_attr__('View Details', 'convertybot'); ?>">
                                                <span class="dashicons dashicons-visibility"></span>
                                            </button>
                                            <button class="action-btn export-product" data-product="<?php echo esc_attr($product->product_id); ?>" title="<?php echo esc_attr__('Export Product Data', 'convertybot'); ?>">
                                                <span class="dashicons dashicons-download"></span>
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                        <?php else: ?>
                        <div class="no-data-state">
                            <div class="no-data-icon">
                                <span class="dashicons dashicons-chart-bar"></span>
                            </div>
                            <div class="no-data-content">
                                <h4><?php esc_html_e('No Product Data Available', 'convertybot'); ?></h4>
                                <p><?php esc_html_e('Product analytics will appear here once you have customer interactions.', 'convertybot'); ?></p>
                            </div>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Export Modal -->
    <div id="export-modal" class="analytics-modal" style="display: none;">
        <div class="modal-overlay"></div>
        <div class="modal-content">
            <div class="modal-header">
                <h3><?php esc_html_e('Export Analytics Report', 'convertybot'); ?></h3>
                <button class="modal-close" aria-label="<?php echo esc_attr__('Close', 'convertybot'); ?>">
                    <span class="dashicons dashicons-no"></span>
                </button>
            </div>
            <div class="modal-body">
                <form id="export-form">
                    <div class="export-options">
                        <div class="option-group">
                            <h4><?php esc_html_e('Export Format', 'convertybot'); ?></h4>
                            <div class="radio-group">
                                <label class="radio-option">
                                    <input type="radio" name="export_format" value="pdf" checked>
                                    <span class="radio-custom"></span>
                                    <span class="radio-label"><?php esc_html_e('PDF Report', 'convertybot'); ?></span>
                                </label>
                                <label class="radio-option">
                                    <input type="radio" name="export_format" value="excel">
                                    <span class="radio-custom"></span>
                                    <span class="radio-label"><?php esc_html_e('Excel Spreadsheet', 'convertybot'); ?></span>
                                </label>
                                <label class="radio-option">
                                    <input type="radio" name="export_format" value="csv">
                                    <span class="radio-custom"></span>
                                    <span class="radio-label"><?php esc_html_e('CSV Data', 'convertybot'); ?></span>
                                </label>
                            </div>
                        </div>
                        
                        <div class="option-group">
                            <h4><?php esc_html_e('Include Sections', 'convertybot'); ?></h4>
                            <div class="checkbox-group">
                                <label class="checkbox-option">
                                    <input type="checkbox" name="include_metrics" checked>
                                    <span class="checkbox-custom"></span>
                                    <span class="checkbox-label"><?php esc_html_e('Key Metrics', 'convertybot'); ?></span>
                                </label>
                                <label class="checkbox-option">
                                    <input type="checkbox" name="include_charts" checked>
                                    <span class="checkbox-custom"></span>
                                    <span class="checkbox-label"><?php esc_html_e('Charts & Graphs', 'convertybot'); ?></span>
                                </label>
                                <label class="checkbox-option">
                                    <input type="checkbox" name="include_products" checked>
                                    <span class="checkbox-custom"></span>
                                    <span class="checkbox-label"><?php esc_html_e('Product Performance', 'convertybot'); ?></span>
                                </label>
                                <label class="checkbox-option">
                                    <input type="checkbox" name="include_ai_performance">
                                    <span class="checkbox-custom"></span>
                                    <span class="checkbox-label"><?php esc_html_e('AI Performance Data', 'convertybot'); ?></span>
                                </label>
                            </div>
                        </div>
                    </div>
                </form>
            </div>
            <div class="modal-footer">
                <button class="button button-secondary modal-cancel"><?php esc_html_e('Cancel', 'convertybot'); ?></button>
                <button class="button button-primary export-generate" id="generate-export">
                    <span class="btn-icon dashicons dashicons-download"></span>
                    <?php esc_html_e('Generate Report', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Product Details Modal -->
    <div id="product-details-modal" class="analytics-modal" style="display: none;">
        <div class="modal-overlay"></div>
        <div class="modal-content large-modal">
            <div class="modal-header">
                <h3><?php esc_html_e('Product Details', 'convertybot'); ?></h3>
                <button class="modal-close" aria-label="<?php echo esc_attr__('Close', 'convertybot'); ?>">
                    <span class="dashicons dashicons-no"></span>
                </button>
            </div>
            <div class="modal-body">
                <div id="product-details-content">
                    <!-- Content will be dynamically inserted -->
                    <div class="loading-state">
                        <div class="spinner"></div>
                        <p><?php esc_html_e('Loading product details...', 'convertybot'); ?></p>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="button button-secondary modal-close"><?php esc_html_e('Close', 'convertybot'); ?></button>
                <button class="button button-primary" id="export-this-product">
                    <span class="dashicons dashicons-download"></span>
                    <?php esc_html_e('Export This Product', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Loading Overlay -->
    <div id="loading-overlay" class="loading-overlay" style="display: none;">
        <div class="loading-content">
            <div class="loading-spinner">
                <div class="spinner-circle"></div>
            </div>
            <div class="loading-text"><?php esc_html_e('Processing your request...', 'convertybot'); ?></div>
        </div>
    </div>
</div>

<?php
// Pass PHP data to external JavaScript via wp_add_inline_script
$analytics_config = array(
    'dateRange' => $date_range,
    'comparisonPeriod' => $comparison_period,
    'dashboardData' => array_merge($dashboard_data, array('comparison_data' => $comparison_data))
);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safely encoded JSON for script data
wp_add_inline_script(
    'convertybot-admin-analytics-dashboard',
    'var convertyBotAnalyticsDashboard = ' . wp_json_encode($analytics_config) . ';',
    'before'
);
?>

<?php /* Inline styles removed - now loaded via wp_enqueue_style('convertybot-admin-analytics') */ ?>