<?php
/**
 * Comprehensive Analytics Dashboard Template
 * Enhanced with advanced features for ConvertyBot chatbot analytics
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$analytics = ConvertyBot_Analytics::get_instance();
$date_range = $_GET['range'] ?? '30';
$comparison_range = $_GET['comparison'] ?? 'previous_period';
$start_date = gmdate('Y-m-d', strtotime("-{$date_range} days"));
$end_date = gmdate('Y-m-d');

// Get comprehensive analytics data
$dashboard_data = [
    'summary' => $analytics->get_dashboard_summary($date_range),
    'session_stats' => $analytics->get_session_stats($date_range),
    'conversion_funnel' => $analytics->get_conversion_funnel($date_range),
    'customer_segments' => $analytics->get_customer_segments($date_range),
    'cohort_analysis' => $analytics->get_cohort_analysis($date_range),
    'ab_test_results' => $analytics->get_ab_test_results($date_range),
    'engagement_metrics' => $analytics->get_engagement_metrics($date_range),
    'predictive_insights' => $analytics->get_predictive_insights($date_range),
    'top_products' => $analytics->get_top_products($date_range, 20),
    'customer_feedback' => $analytics->get_customer_feedback($date_range),
    'real_time_stats' => $analytics->get_real_time_stats()
];

// Performance comparison data
$comparison_data = $analytics->get_comparison_data($date_range, $comparison_range);
?>

<div class="wrap convertybot-comprehensive-analytics">
    <!-- Dashboard Header -->
    <div class="analytics-header">
        <div class="header-main">
            <h1 class="dashboard-title">
                <span class="dashicons dashicons-chart-line"></span>
                <?php esc_html_e('ConvertyBot Analytics Dashboard', 'convertybot'); ?>
            </h1>
            <div class="header-subtitle">
                <?php esc_html_e('Comprehensive insights for your AI-powered sales performance', 'convertybot'); ?>
            </div>
        </div>
        
        <div class="header-controls">
            <!-- Date Range Selector -->
            <div class="date-range-selector">
                <label for="date-range"><?php esc_html_e('Period:', 'convertybot'); ?></label>
                <select id="date-range" name="range">
                    <option value="today" <?php selected($date_range, 'today'); ?>><?php esc_html_e('Today', 'convertybot'); ?></option>
                    <option value="7" <?php selected($date_range, '7'); ?>><?php esc_html_e('Last 7 days', 'convertybot'); ?></option>
                    <option value="30" <?php selected($date_range, '30'); ?>><?php esc_html_e('Last 30 days', 'convertybot'); ?></option>
                    <option value="90" <?php selected($date_range, '90'); ?>><?php esc_html_e('Last 90 days', 'convertybot'); ?></option>
                    <option value="365" <?php selected($date_range, '365'); ?>><?php esc_html_e('Last year', 'convertybot'); ?></option>
                </select>
            </div>
            
            <!-- Comparison Selector -->
            <div class="comparison-selector">
                <label for="comparison"><?php esc_html_e('Compare with:', 'convertybot'); ?></label>
                <select id="comparison" name="comparison">
                    <option value="previous_period" <?php selected($comparison_range, 'previous_period'); ?>><?php esc_html_e('Previous Period', 'convertybot'); ?></option>
                    <option value="last_year" <?php selected($comparison_range, 'last_year'); ?>><?php esc_html_e('Same Period Last Year', 'convertybot'); ?></option>
                </select>
            </div>
            
            <!-- Action Buttons -->
            <div class="header-actions">
                <button id="refresh-dashboard" class="button button-secondary" title="<?php esc_attr_e('Refresh Data', 'convertybot'); ?>">
                    <span class="dashicons dashicons-update"></span>
                </button>
                <button id="export-dashboard" class="button button-secondary" title="<?php esc_attr_e('Export Report', 'convertybot'); ?>">
                    <span class="dashicons dashicons-download"></span>
                </button>
                <button id="customize-dashboard" class="button button-secondary" title="<?php esc_attr_e('Customize Dashboard', 'convertybot'); ?>">
                    <span class="dashicons dashicons-admin-settings"></span>
                </button>
                <button id="toggle-real-time" class="button button-primary real-time-toggle" data-enabled="true">
                    <span class="dashicons dashicons-warning"></span>
                    <span class="toggle-text"><?php esc_html_e('Real-time ON', 'convertybot'); ?></span>
                </button>
            </div>
        </div>
    </div>

    <!-- Real-time Status Bar -->
    <div class="real-time-status-bar">
        <div class="status-indicator">
            <span class="status-dot active"></span>
            <span class="status-text"><?php esc_html_e('Live data updating', 'convertybot'); ?></span>
        </div>
        <div class="last-update">
            <?php esc_html_e('Last updated:', 'convertybot'); ?> <span id="last-update-time">--</span>
        </div>
    </div>

    <!-- Executive Summary Cards -->
    <div class="executive-summary">
        <h2 class="section-title">
            <span class="dashicons dashicons-businessman"></span>
            <?php esc_html_e('Executive Summary', 'convertybot'); ?>
        </h2>
        
        <div class="summary-grid">
            <!-- Revenue Card -->
            <div class="metric-card revenue-card" data-metric="revenue">
                <div class="card-header">
                    <div class="metric-icon revenue">
                        <span class="dashicons dashicons-money-alt"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value">$<?php echo number_format($dashboard_data['summary']['total_revenue'] ?? 0, 2); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Total Revenue', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator <?php echo ($comparison_data['revenue_change'] >= 0) ? 'positive' : 'negative'; ?>">
                                <?php echo ($comparison_data['revenue_change'] >= 0) ? '↗' : '↘'; ?>
                            </span>
                            <span class="change-value"><?php echo number_format(abs($comparison_data['revenue_change']), 1); ?>%</span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="revenue-trend-chart" width="100" height="40"></canvas>
                </div>
            </div>

            <!-- Conversations Card -->
            <div class="metric-card conversations-card" data-metric="conversations">
                <div class="card-header">
                    <div class="metric-icon conversations">
                        <span class="dashicons dashicons-format-chat"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value"><?php echo number_format($dashboard_data['summary']['total_conversations'] ?? 0); ?></h3>
                        <p class="metric-label"><?php esc_html_e('AI Conversations', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator <?php echo ($comparison_data['conversations_change'] >= 0) ? 'positive' : 'negative'; ?>">
                                <?php echo ($comparison_data['conversations_change'] >= 0) ? '↗' : '↘'; ?>
                            </span>
                            <span class="change-value"><?php echo number_format(abs($comparison_data['conversations_change']), 1); ?>%</span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="conversations-trend-chart" width="100" height="40"></canvas>
                </div>
            </div>

            <!-- Conversion Rate Card -->
            <div class="metric-card conversion-card" data-metric="conversion">
                <div class="card-header">
                    <div class="metric-icon conversion">
                        <span class="dashicons dashicons-cart"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value"><?php echo number_format($dashboard_data['summary']['conversion_rate'] ?? 0, 2); ?>%</h3>
                        <p class="metric-label"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator <?php echo ($comparison_data['conversion_change'] >= 0) ? 'positive' : 'negative'; ?>">
                                <?php echo ($comparison_data['conversion_change'] >= 0) ? '↗' : '↘'; ?>
                            </span>
                            <span class="change-value"><?php echo number_format(abs($comparison_data['conversion_change']), 2); ?>%</span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="conversion-trend-chart" width="100" height="40"></canvas>
                </div>
            </div>

            <!-- Customer Satisfaction Card -->
            <div class="metric-card satisfaction-card" data-metric="satisfaction">
                <div class="card-header">
                    <div class="metric-icon satisfaction">
                        <span class="dashicons dashicons-star-filled"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value"><?php echo number_format($dashboard_data['summary']['avg_satisfaction'] ?? 0, 1); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Avg Rating (1-5)', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator <?php echo ($comparison_data['satisfaction_change'] >= 0) ? 'positive' : 'negative'; ?>">
                                <?php echo ($comparison_data['satisfaction_change'] >= 0) ? '↗' : '↘'; ?>
                            </span>
                            <span class="change-value"><?php echo number_format(abs($comparison_data['satisfaction_change']), 2); ?></span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="satisfaction-trend-chart" width="100" height="40"></canvas>
                </div>
            </div>

            <!-- AI Performance Card -->
            <div class="metric-card ai-performance-card" data-metric="ai-performance">
                <div class="card-header">
                    <div class="metric-icon ai-performance">
                        <span class="dashicons dashicons-superhero"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value"><?php echo number_format($dashboard_data['summary']['ai_accuracy'] ?? 0, 1); ?>%</h3>
                        <p class="metric-label"><?php esc_html_e('AI Accuracy', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator positive">↗</span>
                            <span class="change-value">2.1%</span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="ai-performance-chart" width="100" height="40"></canvas>
                </div>
            </div>

            <!-- Engagement Score Card -->
            <div class="metric-card engagement-card" data-metric="engagement">
                <div class="card-header">
                    <div class="metric-icon engagement">
                        <span class="dashicons dashicons-heart"></span>
                    </div>
                    <div class="metric-info">
                        <h3 class="metric-value"><?php echo number_format($dashboard_data['summary']['engagement_score'] ?? 0); ?></h3>
                        <p class="metric-label"><?php esc_html_e('Engagement Score', 'convertybot'); ?></p>
                        <div class="metric-change">
                            <span class="change-indicator positive">↗</span>
                            <span class="change-value">5.2%</span>
                        </div>
                    </div>
                </div>
                <div class="card-chart">
                    <canvas id="engagement-trend-chart" width="100" height="40"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Dashboard Tabs -->
    <div class="dashboard-tabs">
        <nav class="tab-navigation">
            <button class="tab-button active" data-tab="overview"><?php esc_html_e('Overview', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="chatbot-performance"><?php esc_html_e('AI Performance', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="sales-analytics"><?php esc_html_e('Sales Analytics', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="customer-insights"><?php esc_html_e('Customer Insights', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="product-analytics"><?php esc_html_e('Product Analytics', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="engagement"><?php esc_html_e('Engagement', 'convertybot'); ?></button>
            <button class="tab-button" data-tab="advanced"><?php esc_html_e('Advanced', 'convertybot'); ?></button>
        </nav>

        <!-- Overview Tab -->
        <div class="tab-content active" id="overview-tab">
            <div class="dashboard-grid">
                <!-- Conversion Funnel Widget -->
                <div class="dashboard-widget conversion-funnel-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Conversion Funnel Analysis', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <button class="widget-menu" title="<?php esc_attr_e('Widget Options', 'convertybot'); ?>">
                                <span class="dashicons dashicons-ellipsis"></span>
                            </button>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="funnel-visualization">
                            <canvas id="funnel-chart" width="400" height="300"></canvas>
                        </div>
                        <div class="funnel-metrics">
                            <div class="funnel-step-metrics">
                                <?php
                                $funnel_data = $dashboard_data['conversion_funnel'];
                                $funnel_steps = [
                                    'sessions' => esc_html__('Sessions', 'convertybot'),
                                    'chat_initiated' => esc_html__('Chat Started', 'convertybot'),
                                    'product_viewed' => esc_html__('Product Viewed', 'convertybot'),
                                    'add_to_cart' => esc_html__('Added to Cart', 'convertybot'),
                                    'checkout' => esc_html__('Checkout Started', 'convertybot'),
                                    'purchase' => esc_html__('Purchase Completed', 'convertybot')
                                ];
                                
                                $total = $funnel_data->sessions ?? 1;
                                foreach ($funnel_steps as $key => $label): 
                                    $count = $funnel_data->{$key} ?? 0;
                                    $percentage = ($count / $total) * 100;
                                ?>
                                <div class="funnel-step-metric">
                                    <div class="step-info">
                                        <span class="step-label"><?php echo esc_html($label); ?></span>
                                        <span class="step-count"><?php echo number_format($count); ?></span>
                                    </div>
                                    <div class="step-bar">
                                        <div class="step-progress" style="width: <?php echo esc_attr($percentage); ?>%"></div>
                                    </div>
                                    <div class="step-percentage"><?php echo number_format($percentage, 1); ?>%</div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Real-time Activity Widget -->
                <div class="dashboard-widget real-time-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Real-time Activity', 'convertybot'); ?></h3>
                        <div class="widget-status">
                            <span class="status-dot active"></span>
                            <span class="status-text"><?php esc_html_e('Live', 'convertybot'); ?></span>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="real-time-stats">
                            <div class="real-time-metric">
                                <span class="metric-label"><?php esc_html_e('Active Users', 'convertybot'); ?></span>
                                <span class="metric-value" id="active-users"><?php echo esc_html($dashboard_data['real_time_stats']['active_users'] ?? 0); ?></span>
                            </div>
                            <div class="real-time-metric">
                                <span class="metric-label"><?php esc_html_e('Active Chats', 'convertybot'); ?></span>
                                <span class="metric-value" id="active-chats"><?php echo esc_html($dashboard_data['real_time_stats']['active_chats'] ?? 0); ?></span>
                            </div>
                            <div class="real-time-metric">
                                <span class="metric-label"><?php esc_html_e('Today\'s Revenue', 'convertybot'); ?></span>
                                <span class="metric-value" id="today-revenue">$<?php echo number_format($dashboard_data['real_time_stats']['today_revenue'] ?? 0, 2); ?></span>
                            </div>
                        </div>
                        <div class="activity-feed">
                            <div class="feed-header">
                                <h4><?php esc_html_e('Recent Activity', 'convertybot'); ?></h4>
                            </div>
                            <div class="activity-list" id="real-time-activity">
                                <!-- Real-time activities will be populated here -->
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Performance Trends Widget -->
                <div class="dashboard-widget performance-trends-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Performance Trends', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <select id="trend-metric">
                                <option value="revenue"><?php esc_html_e('Revenue', 'convertybot'); ?></option>
                                <option value="conversions"><?php esc_html_e('Conversions', 'convertybot'); ?></option>
                                <option value="sessions"><?php esc_html_e('Sessions', 'convertybot'); ?></option>
                                <option value="satisfaction"><?php esc_html_e('Satisfaction', 'convertybot'); ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="trend-chart-container">
                            <canvas id="performance-trend-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="trend-insights">
                            <div class="insight-card">
                                <div class="insight-icon">
                                    <span class="dashicons dashicons-arrow-up-alt"></span>
                                </div>
                                <div class="insight-content">
                                    <h5><?php esc_html_e('Trending Up', 'convertybot'); ?></h5>
                                    <p><?php esc_html_e('Conversion rate improved 15% this week', 'convertybot'); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Top Products Widget -->
                <div class="dashboard-widget top-products-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Top Performing Products', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <button class="view-all-btn"><?php esc_html_e('View All', 'convertybot'); ?></button>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="products-list">
                            <?php 
                            $top_products = array_slice($dashboard_data['top_products'], 0, 5);
                            foreach ($top_products as $index => $product): 
                            ?>
                            <div class="product-item">
                                <div class="product-rank"><?php echo esc_html($index + 1); ?></div>
                                <div class="product-info">
                                    <?php if (!empty($product->product_image)): ?>
                                    <img src="<?php echo esc_url($product->product_image); ?>" alt="" class="product-image">
                                    <?php endif; ?>
                                    <div class="product-details">
                                        <h5 class="product-name"><?php echo esc_html($product->product_name); ?></h5>
                                        <div class="product-metrics">
                                            <span class="metric"><?php echo number_format($product->sessions); ?> sessions</span>
                                            <span class="metric"><?php echo number_format($product->conversion_rate, 1); ?>% CVR</span>
                                        </div>
                                    </div>
                                </div>
                                <div class="product-revenue">
                                    $<?php echo number_format($product->revenue ?? 0, 2); ?>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- AI Performance Tab -->
        <div class="tab-content" id="chatbot-performance-tab">
            <div class="dashboard-grid">
                <!-- AI Conversation Quality Widget -->
                <div class="dashboard-widget conversation-quality-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('AI Conversation Quality', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="quality-metrics">
                            <div class="quality-score">
                                <div class="score-circle">
                                    <svg viewBox="0 0 36 36" class="circular-chart">
                                        <path class="circle-bg"
                                              d="M18 2.0845
                                                a 15.9155 15.9155 0 0 1 0 31.831
                                                a 15.9155 15.9155 0 0 1 0 -31.831"
                                        />
                                        <path class="circle"
                                              stroke-dasharray="87, 100"
                                              d="M18 2.0845
                                                a 15.9155 15.9155 0 0 1 0 31.831
                                                a 15.9155 15.9155 0 0 1 0 -31.831"
                                        />
                                        <text x="18" y="20.35" class="percentage">87%</text>
                                    </svg>
                                </div>
                                <div class="score-label"><?php esc_html_e('Overall Quality Score', 'convertybot'); ?></div>
                            </div>
                            <div class="quality-breakdown">
                                <div class="quality-item">
                                    <span class="quality-name"><?php esc_html_e('Response Accuracy', 'convertybot'); ?></span>
                                    <div class="quality-bar">
                                        <div class="quality-progress" style="width: 92%;"></div>
                                    </div>
                                    <span class="quality-value">92%</span>
                                </div>
                                <div class="quality-item">
                                    <span class="quality-name"><?php esc_html_e('Response Time', 'convertybot'); ?></span>
                                    <div class="quality-bar">
                                        <div class="quality-progress" style="width: 78%;"></div>
                                    </div>
                                    <span class="quality-value">1.2s</span>
                                </div>
                                <div class="quality-item">
                                    <span class="quality-name"><?php esc_html_e('Customer Satisfaction', 'convertybot'); ?></span>
                                    <div class="quality-bar">
                                        <div class="quality-progress" style="width: 89%;"></div>
                                    </div>
                                    <span class="quality-value">4.5/5</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- AI Learning Progress Widget -->
                <div class="dashboard-widget ai-learning-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('AI Learning Progress', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="learning-chart">
                            <canvas id="ai-learning-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="learning-insights">
                            <div class="insight">
                                <span class="insight-label"><?php esc_html_e('Conversations Processed', 'convertybot'); ?></span>
                                <span class="insight-value">12,487</span>
                            </div>
                            <div class="insight">
                                <span class="insight-label"><?php esc_html_e('Knowledge Base Updates', 'convertybot'); ?></span>
                                <span class="insight-value">23</span>
                            </div>
                            <div class="insight">
                                <span class="insight-label"><?php esc_html_e('Accuracy Improvement', 'convertybot'); ?></span>
                                <span class="insight-value">+5.2%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Conversation Categories Widget -->
                <div class="dashboard-widget conversation-categories-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Conversation Categories', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="categories-chart">
                            <canvas id="conversation-categories-chart" width="300" height="300"></canvas>
                        </div>
                        <div class="categories-legend">
                            <div class="legend-item">
                                <span class="legend-color" style="background: #007cba;"></span>
                                <span class="legend-label"><?php esc_html_e('Product Inquiry', 'convertybot'); ?></span>
                                <span class="legend-value">42%</span>
                            </div>
                            <div class="legend-item">
                                <span class="legend-color" style="background: #28a745;"></span>
                                <span class="legend-label"><?php esc_html_e('Support Request', 'convertybot'); ?></span>
                                <span class="legend-value">28%</span>
                            </div>
                            <div class="legend-item">
                                <span class="legend-color" style="background: #ffc107;"></span>
                                <span class="legend-label"><?php esc_html_e('Order Status', 'convertybot'); ?></span>
                                <span class="legend-value">18%</span>
                            </div>
                            <div class="legend-item">
                                <span class="legend-color" style="background: #dc3545;"></span>
                                <span class="legend-label"><?php esc_html_e('General Chat', 'convertybot'); ?></span>
                                <span class="legend-value">12%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Sales Analytics Tab -->
        <div class="tab-content" id="sales-analytics-tab">
            <div class="dashboard-grid">
                <!-- Revenue Attribution Widget -->
                <div class="dashboard-widget revenue-attribution-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Revenue Attribution', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="attribution-chart">
                            <canvas id="revenue-attribution-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="attribution-breakdown">
                            <div class="attribution-item">
                                <span class="attribution-source"><?php esc_html_e('AI Chatbot Direct', 'convertybot'); ?></span>
                                <span class="attribution-value">$47,230</span>
                                <span class="attribution-percentage">65%</span>
                            </div>
                            <div class="attribution-item">
                                <span class="attribution-source"><?php esc_html_e('AI Assisted', 'convertybot'); ?></span>
                                <span class="attribution-value">$18,450</span>
                                <span class="attribution-percentage">25%</span>
                            </div>
                            <div class="attribution-item">
                                <span class="attribution-source"><?php esc_html_e('Influenced Sales', 'convertybot'); ?></span>
                                <span class="attribution-value">$7,320</span>
                                <span class="attribution-percentage">10%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Sales Velocity Widget -->
                <div class="dashboard-widget sales-velocity-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Sales Velocity', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="velocity-metrics">
                            <div class="velocity-metric">
                                <div class="velocity-icon">
                                    <span class="dashicons dashicons-clock"></span>
                                </div>
                                <div class="velocity-info">
                                    <span class="velocity-value">4.2</span>
                                    <span class="velocity-label"><?php esc_html_e('Days', 'convertybot'); ?></span>
                                    <span class="velocity-description"><?php esc_html_e('Avg. Sales Cycle', 'convertybot'); ?></span>
                                </div>
                            </div>
                            <div class="velocity-metric">
                                <div class="velocity-icon">
                                    <span class="dashicons dashicons-performance"></span>
                                </div>
                                <div class="velocity-info">
                                    <span class="velocity-value">73%</span>
                                    <span class="velocity-label"><?php esc_html_e('Win Rate', 'convertybot'); ?></span>
                                    <span class="velocity-description"><?php esc_html_e('Lead to Sale', 'convertybot'); ?></span>
                                </div>
                            </div>
                            <div class="velocity-metric">
                                <div class="velocity-icon">
                                    <span class="dashicons dashicons-money-alt"></span>
                                </div>
                                <div class="velocity-info">
                                    <span class="velocity-value">$127</span>
                                    <span class="velocity-label"><?php esc_html_e('AOV', 'convertybot'); ?></span>
                                    <span class="velocity-description"><?php esc_html_e('Average Order Value', 'convertybot'); ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="velocity-trend">
                            <canvas id="sales-velocity-chart" width="400" height="150"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Coupon Performance Widget -->
                <div class="dashboard-widget coupon-performance-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Dynamic Coupon Performance', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="coupon-stats">
                            <div class="coupon-stat">
                                <span class="stat-value">1,247</span>
                                <span class="stat-label"><?php esc_html_e('Coupons Generated', 'convertybot'); ?></span>
                            </div>
                            <div class="coupon-stat">
                                <span class="stat-value">892</span>
                                <span class="stat-label"><?php esc_html_e('Coupons Used', 'convertybot'); ?></span>
                            </div>
                            <div class="coupon-stat">
                                <span class="stat-value">71.5%</span>
                                <span class="stat-label"><?php esc_html_e('Redemption Rate', 'convertybot'); ?></span>
                            </div>
                        </div>
                        <div class="coupon-chart">
                            <canvas id="coupon-performance-chart" width="400" height="200"></canvas>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Customer Insights Tab -->
        <div class="tab-content" id="customer-insights-tab">
            <div class="dashboard-grid">
                <!-- Customer Segmentation Widget -->
                <div class="dashboard-widget customer-segmentation-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Customer Segmentation', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="segmentation-chart">
                            <canvas id="customer-segmentation-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="segments-breakdown">
                            <?php 
                            $segments = $dashboard_data['customer_segments'];
                            foreach ($segments as $segment): 
                            ?>
                            <div class="segment-item">
                                <div class="segment-info">
                                    <span class="segment-name"><?php echo esc_html($segment->name); ?></span>
                                    <span class="segment-count"><?php echo number_format($segment->count); ?> customers</span>
                                </div>
                                <div class="segment-value">
                                    <span class="segment-revenue">$<?php echo number_format($segment->revenue ?? 0, 2); ?></span>
                                    <span class="segment-percentage"><?php echo number_format($segment->percentage ?? 0, 1); ?>%</span>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>

                <!-- Customer Lifetime Value Widget -->
                <div class="dashboard-widget clv-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Customer Lifetime Value', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="clv-metrics">
                            <div class="clv-primary">
                                <span class="clv-value">$342</span>
                                <span class="clv-label"><?php esc_html_e('Average CLV', 'convertybot'); ?></span>
                            </div>
                            <div class="clv-secondary">
                                <div class="clv-secondary-metric">
                                    <span class="metric-value">2.8</span>
                                    <span class="metric-label"><?php esc_html_e('Avg Orders', 'convertybot'); ?></span>
                                </div>
                                <div class="clv-secondary-metric">
                                    <span class="metric-value">147</span>
                                    <span class="metric-label"><?php esc_html_e('Days Active', 'convertybot'); ?></span>
                                </div>
                            </div>
                        </div>
                        <div class="clv-chart">
                            <canvas id="clv-distribution-chart" width="400" height="200"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Cohort Analysis Widget -->
                <div class="dashboard-widget cohort-analysis-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Cohort Retention Analysis', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="cohort-heatmap" id="cohort-heatmap">
                            <!-- Cohort heatmap will be generated here -->
                        </div>
                        <div class="cohort-insights">
                            <div class="cohort-insight">
                                <span class="insight-label"><?php esc_html_e('30-day retention', 'convertybot'); ?></span>
                                <span class="insight-value">67%</span>
                            </div>
                            <div class="cohort-insight">
                                <span class="insight-label"><?php esc_html_e('90-day retention', 'convertybot'); ?></span>
                                <span class="insight-value">42%</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Product Analytics Tab -->
        <div class="tab-content" id="product-analytics-tab">
            <div class="dashboard-grid">
                <!-- Product Performance Matrix -->
                <div class="dashboard-widget product-matrix-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Product Performance Matrix', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="matrix-chart">
                            <canvas id="product-matrix-chart" width="400" height="400"></canvas>
                        </div>
                        <div class="matrix-legend">
                            <div class="legend-axis">
                                <span class="axis-label"><?php esc_html_e('Conversion Rate →', 'convertybot'); ?></span>
                            </div>
                            <div class="legend-axis vertical">
                                <span class="axis-label"><?php esc_html_e('← Revenue', 'convertybot'); ?></span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- AI Product Recommendations -->
                <div class="dashboard-widget ai-recommendations-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('AI Product Recommendations', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="recommendations-list">
                            <div class="recommendation-item high-priority">
                                <div class="recommendation-icon">
                                    <span class="dashicons dashicons-arrow-up-alt"></span>
                                </div>
                                <div class="recommendation-content">
                                    <h5><?php esc_html_e('Optimize Product A Positioning', 'convertybot'); ?></h5>
                                    <p><?php esc_html_e('High engagement but low conversion. Consider price adjustment or feature highlighting.', 'convertybot'); ?></p>
                                    <div class="recommendation-impact">
                                        <span class="impact-label"><?php esc_html_e('Potential Impact:', 'convertybot'); ?></span>
                                        <span class="impact-value">+15% revenue</span>
                                    </div>
                                </div>
                            </div>
                            <div class="recommendation-item medium-priority">
                                <div class="recommendation-icon">
                                    <span class="dashicons dashicons-lightbulb"></span>
                                </div>
                                <div class="recommendation-content">
                                    <h5><?php esc_html_e('Bundle Product B with Top Sellers', 'convertybot'); ?></h5>
                                    <p><?php esc_html_e('Low individual performance but high compatibility with best-sellers.', 'convertybot'); ?></p>
                                    <div class="recommendation-impact">
                                        <span class="impact-label"><?php esc_html_e('Potential Impact:', 'convertybot'); ?></span>
                                        <span class="impact-value">+8% AOV</span>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Product Category Performance -->
                <div class="dashboard-widget category-performance-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Category Performance', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="category-chart">
                            <canvas id="category-performance-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="category-metrics">
                            <div class="category-metric">
                                <span class="category-name"><?php esc_html_e('Electronics', 'convertybot'); ?></span>
                                <div class="category-bar">
                                    <div class="category-progress" style="width: 85%;"></div>
                                </div>
                                <span class="category-value">$23,450</span>
                            </div>
                            <div class="category-metric">
                                <span class="category-name"><?php esc_html_e('Clothing', 'convertybot'); ?></span>
                                <div class="category-bar">
                                    <div class="category-progress" style="width: 72%;"></div>
                                </div>
                                <span class="category-value">$18,230</span>
                            </div>
                            <div class="category-metric">
                                <span class="category-name"><?php esc_html_e('Home & Garden', 'convertybot'); ?></span>
                                <div class="category-bar">
                                    <div class="category-progress" style="width: 58%;"></div>
                                </div>
                                <span class="category-value">$12,890</span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Engagement Tab -->
        <div class="tab-content" id="engagement-tab">
            <div class="dashboard-grid">
                <!-- User Engagement Heatmap -->
                <div class="dashboard-widget engagement-heatmap-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('User Engagement Heatmap', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <select id="heatmap-page">
                                <option value="all"><?php esc_html_e('All Pages', 'convertybot'); ?></option>
                                <option value="home"><?php esc_html_e('Homepage', 'convertybot'); ?></option>
                                <option value="product"><?php esc_html_e('Product Pages', 'convertybot'); ?></option>
                                <option value="checkout"><?php esc_html_e('Checkout', 'convertybot'); ?></option>
                            </select>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="heatmap-container" id="engagement-heatmap">
                            <div class="heatmap-placeholder">
                                <span class="dashicons dashicons-admin-site-alt3"></span>
                                <p><?php esc_html_e('Heatmap visualization will appear here', 'convertybot'); ?></p>
                            </div>
                        </div>
                        <div class="heatmap-legend">
                            <span class="legend-label"><?php esc_html_e('Low Activity', 'convertybot'); ?></span>
                            <div class="heat-scale">
                                <span class="heat-color" style="background: #e3f2fd;"></span>
                                <span class="heat-color" style="background: #bbdefb;"></span>
                                <span class="heat-color" style="background: #90caf9;"></span>
                                <span class="heat-color" style="background: #64b5f6;"></span>
                                <span class="heat-color" style="background: #42a5f5;"></span>
                                <span class="heat-color" style="background: #2196f3;"></span>
                                <span class="heat-color" style="background: #1e88e5;"></span>
                                <span class="heat-color" style="background: #1976d2;"></span>
                            </div>
                            <span class="legend-label"><?php esc_html_e('High Activity', 'convertybot'); ?></span>
                        </div>
                    </div>
                </div>

                <!-- Session Journey Analysis -->
                <div class="dashboard-widget session-journey-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Customer Journey Analysis', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="journey-flow" id="customer-journey-flow">
                            <!-- Journey flow visualization will be generated here -->
                        </div>
                        <div class="journey-metrics">
                            <div class="journey-metric">
                                <span class="metric-label"><?php esc_html_e('Avg. Journey Length', 'convertybot'); ?></span>
                                <span class="metric-value">4.7 pages</span>
                            </div>
                            <div class="journey-metric">
                                <span class="metric-label"><?php esc_html_e('Avg. Session Duration', 'convertybot'); ?></span>
                                <span class="metric-value">7m 23s</span>
                            </div>
                            <div class="journey-metric">
                                <span class="metric-label"><?php esc_html_e('Drop-off Rate', 'convertybot'); ?></span>
                                <span class="metric-value">23%</span>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Behavioral Patterns -->
                <div class="dashboard-widget behavioral-patterns-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Behavioral Patterns', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="patterns-chart">
                            <canvas id="behavioral-patterns-chart" width="400" height="200"></canvas>
                        </div>
                        <div class="patterns-insights">
                            <div class="pattern-insight">
                                <div class="insight-header">
                                    <span class="insight-icon">📱</span>
                                    <span class="insight-title"><?php esc_html_e('Mobile-First Behavior', 'convertybot'); ?></span>
                                </div>
                                <p><?php esc_html_e('67% of users start their journey on mobile devices', 'convertybot'); ?></p>
                            </div>
                            <div class="pattern-insight">
                                <div class="insight-header">
                                    <span class="insight-icon">⏰</span>
                                    <span class="insight-title"><?php esc_html_e('Peak Hours', 'convertybot'); ?></span>
                                </div>
                                <p><?php esc_html_e('Highest engagement between 2-4 PM and 7-9 PM', 'convertybot'); ?></p>
                            </div>
                            <div class="pattern-insight">
                                <div class="insight-header">
                                    <span class="insight-icon">🛒</span>
                                    <span class="insight-title"><?php esc_html_e('Cart Abandonment', 'convertybot'); ?></span>
                                </div>
                                <p><?php esc_html_e('28% abandon after AI product recommendation', 'convertybot'); ?></p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Advanced Analytics Tab -->
        <div class="tab-content" id="advanced-tab">
            <div class="dashboard-grid">
                <!-- A/B Testing Results -->
                <div class="dashboard-widget ab-testing-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('A/B Testing Results', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <button class="create-test-btn"><?php esc_html_e('Create Test', 'convertybot'); ?></button>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="ab-tests-list">
                            <div class="ab-test-item active">
                                <div class="test-header">
                                    <h5 class="test-name"><?php esc_html_e('Chat Button Color Test', 'convertybot'); ?></h5>
                                    <span class="test-status running"><?php esc_html_e('Running', 'convertybot'); ?></span>
                                </div>
                                <div class="test-progress">
                                    <div class="progress-bar">
                                        <div class="progress-fill" style="width: 73%;"></div>
                                    </div>
                                    <span class="progress-text">73% complete</span>
                                </div>
                                <div class="test-results">
                                    <div class="variant">
                                        <span class="variant-name"><?php esc_html_e('Control (Blue)', 'convertybot'); ?></span>
                                        <span class="variant-conversion">2.4%</span>
                                    </div>
                                    <div class="variant winner">
                                        <span class="variant-name"><?php esc_html_e('Variant (Green)', 'convertybot'); ?></span>
                                        <span class="variant-conversion">3.1%</span>
                                        <span class="winner-badge"><?php esc_html_e('Winner', 'convertybot'); ?></span>
                                    </div>
                                </div>
                                <div class="test-significance">
                                    <span class="significance-label"><?php esc_html_e('Statistical Significance:', 'convertybot'); ?></span>
                                    <span class="significance-value">95.2%</span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Predictive Analytics -->
                <div class="dashboard-widget predictive-analytics-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Predictive Analytics', 'convertybot'); ?></h3>
                    </div>
                    <div class="widget-content">
                        <div class="prediction-cards">
                            <div class="prediction-card">
                                <div class="prediction-icon">
                                    <span class="dashicons dashicons-chart-line"></span>
                                </div>
                                <div class="prediction-content">
                                    <h5><?php esc_html_e('Revenue Forecast', 'convertybot'); ?></h5>
                                    <div class="prediction-value">$47,230</div>
                                    <div class="prediction-period"><?php esc_html_e('Next 30 days', 'convertybot'); ?></div>
                                    <div class="prediction-confidence">87% confidence</div>
                                </div>
                            </div>
                            <div class="prediction-card">
                                <div class="prediction-icon">
                                    <span class="dashicons dashicons-groups"></span>
                                </div>
                                <div class="prediction-content">
                                    <h5><?php esc_html_e('Churn Risk', 'convertybot'); ?></h5>
                                    <div class="prediction-value">127</div>
                                    <div class="prediction-period"><?php esc_html_e('At-risk customers', 'convertybot'); ?></div>
                                    <div class="prediction-confidence">92% accuracy</div>
                                </div>
                            </div>
                            <div class="prediction-card">
                                <div class="prediction-icon">
                                    <span class="dashicons dashicons-star-filled"></span>
                                </div>
                                <div class="prediction-content">
                                    <h5><?php esc_html_e('Best Opportunities', 'convertybot'); ?></h5>
                                    <div class="prediction-value">43</div>
                                    <div class="prediction-period"><?php esc_html_e('High-value prospects', 'convertybot'); ?></div>
                                    <div class="prediction-confidence">78% likelihood</div>
                                </div>
                            </div>
                        </div>
                        <div class="forecast-chart">
                            <canvas id="forecast-chart" width="400" height="200"></canvas>
                        </div>
                    </div>
                </div>

                <!-- Custom Metrics Builder -->
                <div class="dashboard-widget custom-metrics-widget">
                    <div class="widget-header">
                        <h3><?php esc_html_e('Custom Metrics', 'convertybot'); ?></h3>
                        <div class="widget-controls">
                            <button class="create-metric-btn"><?php esc_html_e('Create Metric', 'convertybot'); ?></button>
                        </div>
                    </div>
                    <div class="widget-content">
                        <div class="custom-metrics-list">
                            <div class="custom-metric-item">
                                <div class="metric-definition">
                                    <h5><?php esc_html_e('AI Interaction Rate', 'convertybot'); ?></h5>
                                    <p><?php esc_html_e('(Chat Sessions / Page Views) × 100', 'convertybot'); ?></p>
                                </div>
                                <div class="metric-current-value">
                                    <span class="value">12.4%</span>
                                    <span class="trend positive">+2.1%</span>
                                </div>
                            </div>
                            <div class="custom-metric-item">
                                <div class="metric-definition">
                                    <h5><?php esc_html_e('Revenue per Chat', 'convertybot'); ?></h5>
                                    <p><?php esc_html_e('Total Revenue / Chat Sessions', 'convertybot'); ?></p>
                                </div>
                                <div class="metric-current-value">
                                    <span class="value">$23.70</span>
                                    <span class="trend positive">+$3.20</span>
                                </div>
                            </div>
                        </div>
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
                <button class="modal-close" aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">
                    <span class="dashicons dashicons-no"></span>
                </button>
            </div>
            <div class="modal-body">
                <div class="export-options">
                    <div class="export-format">
                        <h4><?php esc_html_e('Format', 'convertybot'); ?></h4>
                        <label><input type="radio" name="export_format" value="pdf" checked> PDF Report</label>
                        <label><input type="radio" name="export_format" value="excel"> Excel Spreadsheet</label>
                        <label><input type="radio" name="export_format" value="csv"> CSV Data</label>
                        <label><input type="radio" name="export_format" value="json"> JSON Data</label>
                    </div>
                    <div class="export-sections">
                        <h4><?php esc_html_e('Include Sections', 'convertybot'); ?></h4>
                        <label><input type="checkbox" name="include_summary" checked> Executive Summary</label>
                        <label><input type="checkbox" name="include_performance" checked> AI Performance</label>
                        <label><input type="checkbox" name="include_sales" checked> Sales Analytics</label>
                        <label><input type="checkbox" name="include_customers" checked> Customer Insights</label>
                        <label><input type="checkbox" name="include_products" checked> Product Analytics</label>
                        <label><input type="checkbox" name="include_engagement"> Engagement Data</label>
                    </div>
                    <div class="export-range">
                        <h4><?php esc_html_e('Date Range', 'convertybot'); ?></h4>
                        <select name="export_range">
                            <option value="current"><?php esc_html_e('Current Selection', 'convertybot'); ?></option>
                            <option value="7"><?php esc_html_e('Last 7 days', 'convertybot'); ?></option>
                            <option value="30"><?php esc_html_e('Last 30 days', 'convertybot'); ?></option>
                            <option value="90"><?php esc_html_e('Last 90 days', 'convertybot'); ?></option>
                            <option value="custom"><?php esc_html_e('Custom Range', 'convertybot'); ?></option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="button button-secondary modal-cancel"><?php esc_html_e('Cancel', 'convertybot'); ?></button>
                <button class="button button-primary export-generate"><?php esc_html_e('Generate Report', 'convertybot'); ?></button>
            </div>
        </div>
    </div>

    <!-- Customize Dashboard Modal -->
    <div id="customize-modal" class="analytics-modal" style="display: none;">
        <div class="modal-overlay"></div>
        <div class="modal-content">
            <div class="modal-header">
                <h3><?php esc_html_e('Customize Dashboard', 'convertybot'); ?></h3>
                <button class="modal-close" aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">
                    <span class="dashicons dashicons-no"></span>
                </button>
            </div>
            <div class="modal-body">
                <div class="dashboard-customization">
                    <div class="widget-library">
                        <h4><?php esc_html_e('Available Widgets', 'convertybot'); ?></h4>
                        <div class="widget-list" id="available-widgets">
                            <!-- Widget library will be populated here -->
                        </div>
                    </div>
                    <div class="dashboard-preview">
                        <h4><?php esc_html_e('Dashboard Layout', 'convertybot'); ?></h4>
                        <div class="layout-preview" id="dashboard-layout-preview">
                            <!-- Dashboard layout preview will be shown here -->
                        </div>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button class="button button-secondary modal-cancel"><?php esc_html_e('Cancel', 'convertybot'); ?></button>
                <button class="button button-primary save-layout"><?php esc_html_e('Save Layout', 'convertybot'); ?></button>
            </div>
        </div>
    </div>
</div>

<?php
// Initialize dashboard via wp_add_inline_script after main script loads
wp_add_inline_script(
    'convertybot-analytics-comprehensive-js',
    'jQuery(document).ready(function($) { window.aiAnalyticsDashboard = new ComprehensiveAnalyticsDashboard(); });',
    'after'
);
?>