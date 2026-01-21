<?php
/**
 * Visitor Journeys Admin Template
 * Shows comprehensive visitor engagement tracking with detailed journey timelines
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Get plugin instance for API URL
$plugin_instance = convertybot();
$api_url = '';
if ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) {
    $api_url = $plugin_instance->get_api_url();
}

// Get shop domain
$shop_domain = wp_parse_url(get_site_url(), PHP_URL_HOST);
?>

<div class="wrap convertybot-visitor-journeys" id="visitor-journeys-dashboard">

    <!-- Dashboard Header -->
    <div class="journeys-header">
        <div class="header-title-section">
            <div class="title-icon">
                <span class="dashicons dashicons-location-alt"></span>
            </div>
            <div class="title-content">
                <h1 class="dashboard-title"><?php esc_html_e('Visitor Journeys', 'convertybot'); ?></h1>
                <p class="dashboard-subtitle"><?php esc_html_e('Track and analyze complete visitor behavior patterns and engagement', 'convertybot'); ?></p>
            </div>
        </div>

        <div class="header-controls-section">
            <button type="button" id="refresh-data-btn" class="button button-secondary">
                <span class="dashicons dashicons-update"></span>
                <?php esc_html_e('Refresh', 'convertybot'); ?>
            </button>
        </div>
    </div>

    <!-- Filters Section -->
    <div class="journeys-filters-card">
        <div class="filters-row">
            <div class="filter-group">
                <label for="date-range-select"><?php esc_html_e('Date Range:', 'convertybot'); ?></label>
                <select id="date-range-select" name="date_range" class="filter-select">
                    <option value="today"><?php esc_html_e('Today', 'convertybot'); ?></option>
                    <option value="7" selected><?php esc_html_e('Last 7 days', 'convertybot'); ?></option>
                    <option value="30"><?php esc_html_e('Last 30 days', 'convertybot'); ?></option>
                    <option value="90"><?php esc_html_e('Last 90 days', 'convertybot'); ?></option>
                    <option value="custom"><?php esc_html_e('Custom Range', 'convertybot'); ?></option>
                </select>
            </div>

            <div class="filter-group custom-date-inputs" style="display: none;">
                <label for="start-date"><?php esc_html_e('From:', 'convertybot'); ?></label>
                <input type="date" id="start-date" name="start_date" class="filter-input">

                <label for="end-date"><?php esc_html_e('To:', 'convertybot'); ?></label>
                <input type="date" id="end-date" name="end_date" class="filter-input">
            </div>

            <div class="filter-group">
                <label for="status-filter"><?php esc_html_e('Status:', 'convertybot'); ?></label>
                <select id="status-filter" name="status" class="filter-select">
                    <option value=""><?php esc_html_e('All Statuses', 'convertybot'); ?></option>
                    <option value="active"><?php esc_html_e('Active', 'convertybot'); ?></option>
                    <option value="abandoned"><?php esc_html_e('Abandoned', 'convertybot'); ?></option>
                    <option value="converted"><?php esc_html_e('Converted', 'convertybot'); ?></option>
                </select>
            </div>

            <div class="filter-group">
                <label for="engagement-filter"><?php esc_html_e('Engagement:', 'convertybot'); ?></label>
                <select id="engagement-filter" name="engagement" class="filter-select">
                    <option value=""><?php esc_html_e('All Levels', 'convertybot'); ?></option>
                    <option value="high"><?php esc_html_e('High (70-100)', 'convertybot'); ?></option>
                    <option value="medium"><?php esc_html_e('Medium (40-69)', 'convertybot'); ?></option>
                    <option value="low"><?php esc_html_e('Low (0-39)', 'convertybot'); ?></option>
                </select>
            </div>

            <div class="filter-group">
                <button type="button" id="apply-filters-btn" class="button button-primary">
                    <span class="dashicons dashicons-filter"></span>
                    <?php esc_html_e('Apply Filters', 'convertybot'); ?>
                </button>
                <button type="button" id="reset-filters-btn" class="button button-secondary">
                    <?php esc_html_e('Reset', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>

    <!-- Overview Stats -->
    <div class="journeys-stats-overview" id="stats-overview" style="display: none;">
        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-groups"></span>
            </div>
            <div class="stat-content">
                <div class="stat-label"><?php esc_html_e('Total Sessions', 'convertybot'); ?></div>
                <div class="stat-value" id="stat-total-sessions">0</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-chart-line"></span>
            </div>
            <div class="stat-content">
                <div class="stat-label"><?php esc_html_e('Avg. Engagement', 'convertybot'); ?></div>
                <div class="stat-value" id="stat-avg-engagement">0%</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-yes-alt"></span>
            </div>
            <div class="stat-content">
                <div class="stat-label"><?php esc_html_e('Conversion Rate', 'convertybot'); ?></div>
                <div class="stat-value" id="stat-conversion-rate">0%</div>
            </div>
        </div>

        <div class="stat-card">
            <div class="stat-icon">
                <span class="dashicons dashicons-dismiss"></span>
            </div>
            <div class="stat-content">
                <div class="stat-label"><?php esc_html_e('Bounce Rate', 'convertybot'); ?></div>
                <div class="stat-value" id="stat-bounce-rate">0%</div>
            </div>
        </div>
    </div>

    <!-- Sessions List View (Default) -->
    <div id="sessions-list-view" class="journeys-content-view">
        <div class="sessions-list-header">
            <h2><?php esc_html_e('Visitor Sessions', 'convertybot'); ?></h2>
            <div class="list-actions">
                <input type="text" id="search-sessions" placeholder="<?php echo esc_attr__('Search by session or guest ID...', 'convertybot'); ?>" class="search-input">
                <button type="button" id="export-sessions-btn" class="button button-secondary">
                    <span class="dashicons dashicons-download"></span>
                    <?php esc_html_e('Export CSV', 'convertybot'); ?>
                </button>
            </div>
        </div>

        <!-- Loading Spinner -->
        <div id="loading-spinner" class="loading-container">
            <div class="spinner is-active"></div>
            <p><?php esc_html_e('Loading sessions...', 'convertybot'); ?></p>
        </div>

        <!-- Sessions Table -->
        <div id="sessions-table-container" style="display: none;">
            <table class="wp-list-table widefat fixed striped sessions-table">
                <thead>
                    <tr>
                        <th class="session-id-col"><?php esc_html_e('Session ID', 'convertybot'); ?></th>
                        <th class="visitor-col"><?php esc_html_e('Visitor', 'convertybot'); ?></th>
                        <th class="start-time-col"><?php esc_html_e('Start Time', 'convertybot'); ?></th>
                        <th class="duration-col"><?php esc_html_e('Duration', 'convertybot'); ?></th>
                        <th class="engagement-col"><?php esc_html_e('Engagement', 'convertybot'); ?></th>
                        <th class="pages-col"><?php esc_html_e('Pages', 'convertybot'); ?></th>
                        <th class="products-col"><?php esc_html_e('Products', 'convertybot'); ?></th>
                        <th class="status-col"><?php esc_html_e('Status', 'convertybot'); ?></th>
                        <th class="actions-col"><?php esc_html_e('Actions', 'convertybot'); ?></th>
                    </tr>
                </thead>
                <tbody id="sessions-table-body">
                    <!-- Sessions will be inserted here via JavaScript -->
                </tbody>
            </table>

            <!-- Pagination -->
            <div class="tablenav bottom">
                <div class="tablenav-pages" id="pagination-container">
                    <!-- Pagination will be inserted here -->
                </div>
            </div>
        </div>

        <!-- Empty State -->
        <div id="empty-state" class="empty-state" style="display: none;">
            <span class="dashicons dashicons-search"></span>
            <h3><?php esc_html_e('No sessions found', 'convertybot'); ?></h3>
            <p><?php esc_html_e('Try adjusting your filters or check back later.', 'convertybot'); ?></p>
        </div>
    </div>

    <!-- Journey Detail View (Hidden by default) -->
    <div id="journey-detail-view" class="journeys-content-view" style="display: none;">
        <div class="journey-detail-header">
            <button type="button" id="back-to-list-btn" class="button button-secondary">
                <span class="dashicons dashicons-arrow-left-alt"></span>
                <?php esc_html_e('Back to Sessions', 'convertybot'); ?>
            </button>
            <h2 id="journey-session-title"><?php esc_html_e('Session Journey', 'convertybot'); ?></h2>
        </div>

        <!-- Loading Spinner for Journey -->
        <div id="journey-loading-spinner" class="loading-container">
            <div class="spinner is-active"></div>
            <p><?php esc_html_e('Loading journey details...', 'convertybot'); ?></p>
        </div>

        <!-- Journey Content -->
        <div id="journey-content" style="display: none;">
            <!-- Session Summary Card -->
            <div class="journey-summary-card">
                <div class="summary-row">
                    <div class="summary-item">
                        <div class="summary-label"><?php esc_html_e('Duration', 'convertybot'); ?></div>
                        <div class="summary-value" id="journey-duration">-</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label"><?php esc_html_e('Engagement Score', 'convertybot'); ?></div>
                        <div class="summary-value" id="journey-engagement">-</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label"><?php esc_html_e('Pages Visited', 'convertybot'); ?></div>
                        <div class="summary-value" id="journey-pages">-</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label"><?php esc_html_e('Products Viewed', 'convertybot'); ?></div>
                        <div class="summary-value" id="journey-products">-</div>
                    </div>
                    <div class="summary-item">
                        <div class="summary-label"><?php esc_html_e('Status', 'convertybot'); ?></div>
                        <div class="summary-value" id="journey-status">-</div>
                    </div>
                </div>
            </div>

            <!-- Timeline Visualization -->
            <div class="journey-timeline-section">
                <h3><?php esc_html_e('Visitor Journey Timeline', 'convertybot'); ?></h3>
                <div id="journey-timeline" class="timeline-container">
                    <!-- Timeline items will be inserted here -->
                </div>
            </div>

            <!-- Product Engagement Details -->
            <div class="product-engagement-section" id="product-engagement-section" style="display: none;">
                <h3><?php esc_html_e('Product Engagement Details', 'convertybot'); ?></h3>
                <div id="product-engagement-list" class="product-engagement-grid">
                    <!-- Product cards will be inserted here -->
                </div>
            </div>

            <!-- Session Metrics Summary -->
            <div class="session-metrics-section" id="session-metrics-section">
                <h3><?php esc_html_e('Session Metrics', 'convertybot'); ?></h3>
                <div class="metrics-grid">
                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-yes-alt"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Conversion Status', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-conversion-status">-</div>
                        </div>
                    </div>

                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-controls-volumeon"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Total Interactions', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-total-interactions">-</div>
                        </div>
                    </div>

                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-admin-page"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Unique Pages', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-unique-pages">-</div>
                        </div>
                    </div>

                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-clock"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Avg. Time per Page', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-avg-time-page">-</div>
                        </div>
                    </div>

                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-desktop"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Device Type', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-device-type">-</div>
                        </div>
                    </div>

                    <div class="metric-box">
                        <div class="metric-icon">
                            <span class="dashicons dashicons-admin-links"></span>
                        </div>
                        <div class="metric-details">
                            <div class="metric-label"><?php esc_html_e('Referrer', 'convertybot'); ?></div>
                            <div class="metric-value" id="metric-referrer">-</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<!-- Session Row Template -->
<script type="text/template" id="session-row-template">
    <tr class="session-row" data-session-id="{{sessionId}}">
        <td class="session-id-col">
            <code>{{sessionIdShort}}</code>
        </td>
        <td class="visitor-col">
            {{#if isRegisteredUser}}
            <div class="visitor-info visitor-registered">
                <span class="visitor-type-badge registered" title="<?php echo esc_attr__('Registered User', 'convertybot'); ?>">
                    <span class="dashicons dashicons-admin-users"></span>
                </span>
                <div class="visitor-details">
                    <span class="visitor-name">{{userName}}</span>
                    <span class="visitor-email">{{userEmail}}</span>
                    {{#if migratedFromGuest}}
                    <span class="migration-badge" title="<?php echo esc_attr__('Converted from guest', 'convertybot'); ?>">
                        <span class="dashicons dashicons-update"></span> <?php esc_html_e('Converted', 'convertybot'); ?>
                    </span>
                    {{/if}}
                </div>
            </div>
            {{else}}
            <div class="visitor-info visitor-guest">
                <span class="visitor-type-badge guest" title="<?php echo esc_attr__('Guest Visitor', 'convertybot'); ?>">
                    <span class="dashicons dashicons-businessman"></span>
                </span>
                <div class="visitor-details">
                    <code class="guest-id">{{guestIdShort}}</code>
                </div>
            </div>
            {{/if}}
        </td>
        <td class="start-time-col">{{startTimeFormatted}}</td>
        <td class="duration-col">{{durationFormatted}}</td>
        <td class="engagement-col">
            <div class="engagement-bar-container">
                <div class="engagement-bar" style="width: {{engagementScore}}%"></div>
                <span class="engagement-text">{{engagementScore}}%</span>
            </div>
        </td>
        <td class="pages-col">{{pageViews}}</td>
        <td class="products-col">{{productsViewed}}</td>
        <td class="status-col">
            <span class="status-badge status-{{status}}">{{statusLabel}}</span>
        </td>
        <td class="actions-col">
            <button type="button" class="button button-small view-journey-btn" data-session-id="{{sessionId}}">
                <?php esc_html_e('View Journey', 'convertybot'); ?>
            </button>
        </td>
    </tr>
</script>

<!-- Timeline Item Template -->
<script type="text/template" id="timeline-item-template">
    <div class="timeline-item timeline-{{pageType}}">
        <div class="timeline-marker"></div>
        <div class="timeline-content">
            <div class="timeline-header">
                <div class="timeline-time">{{timeFormatted}}</div>
                <div class="timeline-page-type">{{pageTypeLabel}}</div>
            </div>
            <div class="timeline-body">
                <div class="timeline-url">{{url}}</div>
                {{#if productName}}
                <div class="timeline-product">
                    <strong>{{productName}}</strong>
                    {{#if category}}<span class="product-category">{{category}}</span>{{/if}}
                </div>
                {{/if}}
                <div class="timeline-metrics">
                    <span class="metric"><span class="dashicons dashicons-clock"></span> {{timeSpentFormatted}}</span>
                    <span class="metric"><span class="dashicons dashicons-chart-line"></span> {{engagementScore}}% engagement</span>
                    <span class="metric"><span class="dashicons dashicons-controls-volumeon"></span> {{interactions.clicks}} clicks</span>
                    <span class="metric"><span class="dashicons dashicons-admin-page"></span> {{interactions.maxScrollDepth}}% scrolled</span>
                </div>
                {{#if insights}}
                <div class="timeline-insights">
                    {{#each insights}}
                    <span class="insight-badge">{{this}}</span>
                    {{/each}}
                </div>
                {{/if}}
            </div>
        </div>
    </div>
</script>

<?php /* API configuration is now passed via wp_localize_script('convertybot-visitor-journeys-js', 'convertyBotVisitorJourneys') in class-admin.php */ ?>
