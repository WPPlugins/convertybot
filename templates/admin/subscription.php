<?php
/**
 * Subscription & API Management Template
 * Modern design matching visitor-journeys style
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options');
$api_key_encrypted = $options['api_key'] ?? '';
$shop_id = $options['shop_id'] ?? '';

// Get plugin instance for API URL and decryption
$plugin_instance = convertybot();
$api_url = '';
$api_key = '';

if ($plugin_instance) {
    // Get API URL
    if (method_exists($plugin_instance, 'get_api_url')) {
        $api_url = $plugin_instance->get_api_url();
    }

    // Decrypt API key
    if (method_exists($plugin_instance, 'decrypt_api_key')) {
        $api_key = $plugin_instance->decrypt_api_key($api_key_encrypted);
    } else {
        $api_key = $api_key_encrypted;
    }
}

// Fetch real-time subscription data from backend
$subscription_status = 'trial';
$subscription_tier = 'free';
$trial_ends_at = '';
$trial_days_left = 0;
$subscription_ends_at = '';
$api_fetch_error = '';

if ($api_key && $api_url) {
    $full_url = $api_url . '/v1/shops/status';

    $response = wp_remote_get($full_url, array(
        'headers' => array(
            'X-API-Key' => $api_key,
            'Content-Type' => 'application/json'
        ),
        'timeout' => 10,
        'sslverify' => false  // Disable SSL verification for local/test environments
    ));

    if (is_wp_error($response)) {
        $api_fetch_error = 'API Error: ' . $response->get_error_message();
    } elseif (wp_remote_retrieve_response_code($response) !== 200) {
        $api_fetch_error = 'HTTP ' . wp_remote_retrieve_response_code($response);
    } else {
        $body = wp_remote_retrieve_body($response);
        $data = json_decode($body, true);

        if ($data && isset($data['success']) && $data['success']) {
            $shop_data = $data['shop'] ?? array();
            $subscription_status = $shop_data['subscriptionStatus'] ?? 'trial';
            $subscription_tier = $shop_data['subscriptionTier'] ?? 'free';
            $trial_ends_at = $shop_data['trialEndsAt'] ?? '';
            $subscription_ends_at = $shop_data['subscriptionEndsAt'] ?? '';
            $next_billing_date = $shop_data['billing']['nextBillingDate'] ?? '';
            $billing_period = $shop_data['billing']['billingPeriod'] ?? 'monthly';

            // ✅ NEW: Extract usage data
            $usage = $shop_data['usage'] ?? array();
            $limits = $shop_data['limits'] ?? array();

            $conversations_used = $usage['conversationsThisMonth'] ?? 0;
            $conversations_limit = $limits['conversationsPerMonth'] ?? 100;
            $api_calls_used = $usage['apiCallsThisMonth'] ?? 0;
            $api_calls_limit = $limits['apiCalls'] ?? 1000;
            $last_reset_date = $usage['lastResetDate'] ?? '';

            // Check if limits are unlimited (-1)
            $conversations_unlimited = ($conversations_limit == -1);
            $api_calls_unlimited = ($api_calls_limit == -1);

            // Calculate usage percentages (0 for unlimited)
            $conversations_percentage = (!$conversations_unlimited && $conversations_limit > 0) ? min(100, round(($conversations_used / $conversations_limit) * 100)) : 0;
            $api_calls_percentage = (!$api_calls_unlimited && $api_calls_limit > 0) ? min(100, round(($api_calls_used / $api_calls_limit) * 100)) : 0;

            // Calculate next reset date (30 days from last reset)
            $next_reset_date = '';
            if ($last_reset_date) {
                $reset_date = new DateTime($last_reset_date);
                $reset_date->modify('+30 days');
                $next_reset_date = $reset_date->format('Y-m-d\TH:i:s');
            }

            // Calculate trial days remaining
            if ($subscription_status === 'trial' && $trial_ends_at) {
                $trial_end = new DateTime($trial_ends_at);
                $now = new DateTime();
                $diff = $now->diff($trial_end);
                $trial_days_left = $diff->days;
                if ($trial_end < $now) {
                    $trial_days_left = 0;
                    $subscription_status = 'expired';
                }
            }

        } else {
            $api_fetch_error = 'Invalid API response format';
        }
    }
}

// Fallback to cached data if API call fails
if ($api_fetch_error || !$api_key || !$api_url) {
    $subscription_status = $options['subscription_status'] ?? 'trial';
    $subscription_tier = $options['subscription_tier'] ?? 'free';
    $trial_ends_at = $options['trial_ends_at'] ?? '';

    // Fallback usage values
    $conversations_used = 0;
    $conversations_limit = 100;
    $api_calls_used = 0;
    $api_calls_limit = 1000;
    $conversations_unlimited = false;
    $api_calls_unlimited = false;
    $conversations_percentage = 0;
    $api_calls_percentage = 0;
    $next_reset_date = '';

    if ($subscription_status === 'trial' && $trial_ends_at) {
        $trial_end = new DateTime($trial_ends_at);
        $now = new DateTime();
        $diff = $now->diff($trial_end);
        $trial_days_left = $diff->days;
        if ($trial_end < $now) {
            $trial_days_left = 0;
            $subscription_status = 'expired';
        }
    }
}

// Check for success/cancelled parameters from Stripe redirect
$payment_success = isset($_GET['success']) && $_GET['success'] === 'true';
$payment_cancelled = isset($_GET['cancelled']) && $_GET['cancelled'] === 'true';
$session_id = isset($_GET['session_id']) ? sanitize_text_field($_GET['session_id']) : '';

// Tier features with monthly and yearly pricing
$tiers = array(
    'free' => array(
        'name' => __('Free Trial', 'convertybot'),
        'monthlyPrice' => '$0',
        'yearlyPrice' => '$0',
        'period' => '14 days',
        'color' => '#6c757d',
        'icon' => 'dashicons-star-empty',
        'features' => array(
            '100 conversations/month',
            'Basic AI responses',
            'Standard product recommendations',
            'AI-generated smart coupons',
            'Email support'
        )
    ),
    'starter' => array(
        'name' => __('Starter', 'convertybot'),
        'monthlyPrice' => '$49',
        'yearlyPrice' => '$490',
        'yearlySavings' => '2 months free',
        'period' => '/month',
        'color' => '#0073aa',
        'icon' => 'dashicons-star-filled',
        'features' => array(
            '1,000 conversations/month',
            'Advanced AI responses',
            'Smart product recommendations',
            'AI-generated smart coupons',
            'Priority email support',
            'Basic analytics'
        )
    ),
    'professional' => array(
        'name' => __('Professional', 'convertybot'),
        'monthlyPrice' => '$149',
        'yearlyPrice' => '$1,490',
        'yearlySavings' => '2 months free',
        'period' => '/month',
        'color' => '#00a32a',
        'icon' => 'dashicons-awards',
        'features' => array(
            '10,000 conversations/month',
            'Premium AI with GPT-4',
            'AI-powered personalization',
            'Rule-based coupon automation',
            'Live chat support',
            'Advanced analytics',
            'A/B testing',
            'Custom branding'
        )
    ),
    'enterprise' => array(
        'name' => __('Enterprise', 'convertybot'),
        'monthlyPrice' => 'Custom',
        'yearlyPrice' => 'Custom',
        'period' => 'pricing',
        'color' => '#d63638',
        'icon' => 'dashicons-shield',
        'features' => array(
            'Unlimited conversations',
            'Custom AI training',
            'Advanced coupon analytics',
            'Dedicated account manager',
            '24/7 priority support',
            'White-label solution',
            'Custom integrations',
            'SLA guarantee'
        )
    )
);

$current_tier = $tiers[$subscription_tier] ?? $tiers['free'];
?>

<div class="wrap convertybot-subscription" id="subscription-dashboard">

    <!-- Dashboard Header -->
    <div class="subscription-header">
        <div class="header-title-section">
            <div class="title-icon">
                <span class="dashicons dashicons-businessman"></span>
            </div>
            <div class="title-content">
                <h1 class="dashboard-title"><?php esc_html_e('Subscription & API', 'convertybot'); ?></h1>
                <p class="dashboard-subtitle"><?php esc_html_e('Manage your subscription, view usage, and access your API credentials', 'convertybot'); ?></p>
            </div>
        </div>
    </div>

    <?php if ($payment_success): ?>
        <div class="notice notice-success is-dismissible subscription-notice">
            <p>
                <span class="dashicons dashicons-yes-alt"></span>
                <strong><?php esc_html_e('Payment Successful!', 'convertybot'); ?></strong>
                <?php esc_html_e('Your subscription has been upgraded. Changes will be reflected shortly.', 'convertybot'); ?>
                <?php if ($session_id): ?>
                    <?php /* translators: %s: Stripe payment session ID */ ?>
                    <br><small class="notice-meta"><?php printf(esc_html__('Session ID: %s', 'convertybot'), esc_html($session_id)); ?></small>
                <?php endif; ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($payment_cancelled): ?>
        <div class="notice notice-warning is-dismissible subscription-notice">
            <p>
                <span class="dashicons dashicons-info"></span>
                <strong><?php esc_html_e('Payment Cancelled', 'convertybot'); ?></strong>
                <?php esc_html_e('Your payment was cancelled. You can try upgrading again anytime.', 'convertybot'); ?>
            </p>
        </div>
    <?php endif; ?>

    <?php if ($api_fetch_error): ?>
        <div class="notice notice-error is-dismissible subscription-notice">
            <p>
                <span class="dashicons dashicons-warning"></span>
                <strong><?php esc_html_e('Backend Connection Error', 'convertybot'); ?></strong>
                <?php /* translators: %s: API error message */ ?>
                <?php printf(esc_html__('Failed to fetch real-time status: %s. Showing cached data. Please ensure backend server is running.', 'convertybot'), esc_html($api_fetch_error)); ?>
                <br><small>API URL: <?php echo esc_html($api_url); ?>/v1/shops/status</small>
                <br><small>API Key: <?php echo esc_html(substr($api_key, 0, 20)); ?>...</small>
                <br><small style="color: red;">⚠️ If this message persists, clear WordPress cache and restart web server!</small>
            </p>
        </div>
    <?php endif; ?>

    <!-- Current Plan Card -->
    <div class="current-plan-card">
        <div class="plan-card-header" style="border-left: 4px solid <?php echo esc_attr($current_tier['color']); ?>">
            <div class="plan-badge" style="background: <?php echo esc_attr($current_tier['color']); ?>">
                <span class="dashicons <?php echo esc_attr($current_tier['icon']); ?>"></span>
                <?php echo esc_html($current_tier['name']); ?>
            </div>
            <div class="plan-status">
                <?php if ($subscription_status === 'trial'): ?>
                    <span class="status-pill status-trial">
                        <span class="dashicons dashicons-clock"></span>
                        <?php /* translators: %d: Number of days remaining in trial period */ ?>
                        <?php printf(esc_html__('%d days left', 'convertybot'), intval($trial_days_left)); ?>
                    </span>
                <?php elseif ($subscription_status === 'active'): ?>
                    <span class="status-pill status-active">
                        <span class="dashicons dashicons-yes"></span>
                        <?php esc_html_e('Active', 'convertybot'); ?>
                    </span>
                <?php elseif ($subscription_status === 'expired'): ?>
                    <span class="status-pill status-expired">
                        <span class="dashicons dashicons-warning"></span>
                        <?php esc_html_e('Expired', 'convertybot'); ?>
                    </span>
                <?php endif; ?>
            </div>
        </div>

        <div class="plan-card-body">
            <div class="plan-info-grid">
                <div class="info-item">
                    <span class="info-label"><?php esc_html_e('Plan', 'convertybot'); ?></span>
                    <span class="info-value"><?php echo esc_html($current_tier['name']); ?></span>
                </div>
                <div class="info-item">
                    <span class="info-label"><?php esc_html_e('Price', 'convertybot'); ?></span>
                    <span class="info-value"><?php echo esc_html($current_tier['monthlyPrice']); ?><span class="period"><?php echo esc_html($current_tier['period']); ?></span></span>
                </div>
                <div class="info-item">
                    <span class="info-label"><?php esc_html_e('Status', 'convertybot'); ?></span>
                    <span class="info-value text-capitalize"><?php echo esc_html($subscription_status); ?></span>
                </div>
                <?php
                // Determine which date to display based on subscription status
                $display_date = '';
                $date_label = '';

                if ($subscription_status === 'trial' && $trial_ends_at) {
                    $display_date = $trial_ends_at;
                    $date_label = esc_html__('Trial Ends', 'convertybot');
                } elseif ($subscription_status === 'expired' && $trial_ends_at) {
                    $display_date = $trial_ends_at;
                    $date_label = esc_html__('Expired On', 'convertybot');
                } elseif ($subscription_status === 'active') {
                    // For active subscriptions, use next billing date or subscription ends at
                    if (!empty($next_billing_date)) {
                        $display_date = $next_billing_date;
                    } elseif (!empty($subscription_ends_at)) {
                        $display_date = $subscription_ends_at;
                    }
                    $date_label = esc_html__('Renews On', 'convertybot');
                } elseif ($subscription_status === 'cancelled' && !empty($subscription_ends_at)) {
                    $display_date = $subscription_ends_at;
                    $date_label = esc_html__('Expires On', 'convertybot');
                }

                if ($display_date):
                ?>
                <div class="info-item">
                    <span class="info-label"><?php echo esc_html($date_label); ?></span>
                    <span class="info-value"><?php echo esc_html(gmdate('M j, Y', strtotime($display_date))); ?></span>
                </div>
                <?php endif; ?>
            </div>

            <!-- Subscription Actions -->
            <?php if ($subscription_tier !== 'free' && $subscription_status === 'active'): ?>
            <div class="plan-card-footer">
                <button type="button" class="manage-subscription-btn" id="manage-subscription">
                    <span class="btn-icon-wrapper">
                        <span class="dashicons dashicons-admin-settings"></span>
                    </span>
                    <span class="btn-text"><?php esc_html_e('Manage Subscription', 'convertybot'); ?></span>
                    <span class="btn-arrow">→</span>
                </button>
                <div class="footer-actions-grid">
                    <div class="action-item">
                        <span class="dashicons dashicons-update"></span>
                        <span><?php esc_html_e('Update Payment', 'convertybot'); ?></span>
                    </div>
                    <div class="action-item">
                        <span class="dashicons dashicons-no-alt"></span>
                        <span><?php esc_html_e('Cancel Anytime', 'convertybot'); ?></span>
                    </div>
                    <div class="action-item">
                        <span class="dashicons dashicons-media-text"></span>
                        <span><?php esc_html_e('View Invoices', 'convertybot'); ?></span>
                    </div>
                </div>
            </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- ✅ NEW: Usage Statistics Card -->
    <div class="usage-stats-card">
        <div class="card-header">
            <h2>
                <span class="dashicons dashicons-chart-bar"></span>
                <?php esc_html_e('Usage This Month', 'convertybot'); ?>
            </h2>
            <p class="card-description"><?php esc_html_e('Monitor your current usage against your plan limits', 'convertybot'); ?></p>
        </div>

        <div class="card-body">
            <div class="usage-grid">
                <!-- Conversations Usage -->
                <div class="usage-item <?php echo esc_attr($conversations_unlimited ? 'unlimited' : ''); ?>">
                    <div class="usage-header">
                        <div class="usage-icon conversations">
                            <span class="dashicons dashicons-format-chat"></span>
                        </div>
                        <div class="usage-info">
                            <span class="usage-label"><?php esc_html_e('Conversations', 'convertybot'); ?></span>
                            <span class="usage-count">
                                <strong><?php echo number_format($conversations_used); ?></strong>
                                <?php if ($conversations_unlimited): ?>
                                    <span class="unlimited-badge"><?php esc_html_e('Unlimited', 'convertybot'); ?></span>
                                <?php else: ?>
                                    <span class="usage-separator">/</span>
                                    <span class="usage-limit"><?php echo number_format($conversations_limit); ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if (!$conversations_unlimited): ?>
                        <div class="usage-percentage <?php echo esc_attr($conversations_percentage >= 90 ? 'critical' : ($conversations_percentage >= 70 ? 'warning' : 'normal')); ?>">
                            <?php echo esc_html($conversations_percentage); ?>%
                        </div>
                        <?php else: ?>
                        <div class="usage-percentage unlimited">∞</div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$conversations_unlimited): ?>
                    <div class="usage-progress-bar">
                        <div class="usage-progress <?php echo esc_attr($conversations_percentage >= 90 ? 'critical' : ($conversations_percentage >= 70 ? 'warning' : 'normal')); ?>"
                             style="width: <?php echo esc_html($conversations_percentage); ?>%"></div>
                    </div>
                    <?php if ($conversations_percentage >= 90): ?>
                        <div class="usage-warning">
                            <span class="dashicons dashicons-warning"></span>
                            <?php esc_html_e('You are approaching your conversation limit!', 'convertybot'); ?>
                        </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>

                <!-- API Calls Usage -->
                <div class="usage-item <?php echo esc_attr($api_calls_unlimited ? 'unlimited' : ''); ?>">
                    <div class="usage-header">
                        <div class="usage-icon api-calls">
                            <span class="dashicons dashicons-rest-api"></span>
                        </div>
                        <div class="usage-info">
                            <span class="usage-label"><?php esc_html_e('API Calls', 'convertybot'); ?></span>
                            <span class="usage-count">
                                <strong><?php echo number_format($api_calls_used); ?></strong>
                                <?php if ($api_calls_unlimited): ?>
                                    <span class="unlimited-badge"><?php esc_html_e('Unlimited', 'convertybot'); ?></span>
                                <?php else: ?>
                                    <span class="usage-separator">/</span>
                                    <span class="usage-limit"><?php echo number_format($api_calls_limit); ?></span>
                                <?php endif; ?>
                            </span>
                        </div>
                        <?php if (!$api_calls_unlimited): ?>
                        <div class="usage-percentage <?php echo esc_attr($api_calls_percentage >= 90 ? 'critical' : ($api_calls_percentage >= 70 ? 'warning' : 'normal')); ?>">
                            <?php echo esc_html($api_calls_percentage); ?>%
                        </div>
                        <?php else: ?>
                        <div class="usage-percentage unlimited">∞</div>
                        <?php endif; ?>
                    </div>
                    <?php if (!$api_calls_unlimited): ?>
                    <div class="usage-progress-bar">
                        <div class="usage-progress <?php echo esc_attr($api_calls_percentage >= 90 ? 'critical' : ($api_calls_percentage >= 70 ? 'warning' : 'normal')); ?>"
                             style="width: <?php echo esc_html($api_calls_percentage); ?>%"></div>
                    </div>
                    <?php if ($api_calls_percentage >= 90): ?>
                        <div class="usage-warning">
                            <span class="dashicons dashicons-warning"></span>
                            <?php esc_html_e('You are approaching your API call limit!', 'convertybot'); ?>
                        </div>
                    <?php endif; ?>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Reset Date Info -->
            <?php if ($subscription_status === 'active' && $next_reset_date): ?>
                <div class="usage-reset-info">
                    <span class="dashicons dashicons-calendar-alt"></span>
                    <span class="reset-text">
                        <?php esc_html_e('Usage resets on:', 'convertybot'); ?>
                        <strong><?php echo esc_html(gmdate('F j, Y', strtotime($next_reset_date))); ?></strong>
                    </span>
                </div>
            <?php elseif ($subscription_status === 'trial'): ?>
                <div class="usage-reset-info trial">
                    <span class="dashicons dashicons-info"></span>
                    <span class="reset-text">
                        <?php esc_html_e('Trial period - Usage limits apply. Upgrade for higher limits!', 'convertybot'); ?>
                    </span>
                </div>
            <?php endif; ?>

            <!-- Limit Exceeded Warning -->
            <?php if ($conversations_percentage >= 100 || $api_calls_percentage >= 100): ?>
                <div class="limit-exceeded-alert">
                    <div class="alert-icon">
                        <span class="dashicons dashicons-dismiss"></span>
                    </div>
                    <div class="alert-content">
                        <strong><?php esc_html_e('Limit Exceeded!', 'convertybot'); ?></strong>
                        <p><?php esc_html_e('Your chatbot is temporarily disabled because you have reached your plan limits. Upgrade your plan to restore service immediately.', 'convertybot'); ?></p>
                    </div>
                    <button class="button button-primary alert-upgrade-btn" onclick="document.querySelector('.plans-section').scrollIntoView({behavior: 'smooth'})">
                        <span class="dashicons dashicons-arrow-up-alt"></span>
                        <?php esc_html_e('Upgrade Now', 'convertybot'); ?>
                    </button>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- API Configuration Card -->
    <div class="api-config-card">
        <div class="card-header">
            <h2>
                <span class="dashicons dashicons-admin-network"></span>
                <?php esc_html_e('API Configuration', 'convertybot'); ?>
            </h2>
            <p class="card-description"><?php esc_html_e('Your unique API key for secure backend communication', 'convertybot'); ?></p>
        </div>

        <div class="card-body">
            <div class="api-key-display-modern">
                <div class="api-key-label">
                    <span class="dashicons dashicons-lock"></span>
                    <?php esc_html_e('API Key', 'convertybot'); ?>
                </div>
                <div class="api-key-input-wrapper">
                    <input type="text"
                           id="api-key-field"
                           value="<?php echo esc_attr($api_key); ?>"
                           readonly
                           disabled
                           class="api-key-input">
                    <button type="button" class="button button-primary" id="copy-api-key">
                        <span class="dashicons dashicons-clipboard"></span>
                        <?php esc_html_e('Copy', 'convertybot'); ?>
                    </button>
                </div>
                <p class="api-key-note">
                    <span class="dashicons dashicons-info"></span>
                    <?php esc_html_e('This key is automatically used by the plugin. Keep it secure and do not share publicly.', 'convertybot'); ?>
                </p>

                <!-- Backend API URL -->
                <div class="api-key-label" style="margin-top: 16px;">
                    <span class="dashicons dashicons-admin-site-alt3"></span>
                    <?php esc_html_e('Backend API URL', 'convertybot'); ?>
                </div>
                <div class="api-key-input-wrapper">
                    <input type="url"
                           id="api-url-field"
                           value="<?php echo esc_attr($api_url); ?>"
                           class="api-key-input"
                           placeholder="https://api.convertybot.com/api">
                    <button type="button" class="button button-primary" id="save-api-url">
                        <span class="dashicons dashicons-saved"></span>
                        <?php esc_html_e('Save & Re-register', 'convertybot'); ?>
                    </button>
                </div>
                <p class="api-key-note">
                    <span class="dashicons dashicons-info"></span>
                    <?php esc_html_e('Saving a new URL automatically re-registers the shop with the backend.', 'convertybot'); ?>
                </p>
                <span id="register-result" style="display:block; margin-top: 4px;"></span>
            </div>
        </div>
    </div>

    <!-- Available Plans Grid -->
    <div class="plans-section">
        <div class="section-header">
            <h2>
                <span class="dashicons dashicons-cart"></span>
                <?php esc_html_e('Available Plans', 'convertybot'); ?>
            </h2>
            <p class="section-description"><?php esc_html_e('Choose the plan that best fits your business needs', 'convertybot'); ?></p>

            <!-- Billing Period Toggle -->
            <div class="billing-toggle-wrapper">
                <span class="billing-label"><?php esc_html_e('Monthly', 'convertybot'); ?></span>
                <label class="billing-toggle">
                    <input type="checkbox" id="billing-period-toggle">
                    <span class="toggle-slider"></span>
                </label>
                <span class="billing-label billing-yearly">
                    <?php esc_html_e('Yearly', 'convertybot'); ?>
                    <span class="savings-badge"><?php esc_html_e('2 Months Free', 'convertybot'); ?></span>
                </span>
            </div>
        </div>

        <div class="plans-grid">
            <?php foreach ($tiers as $tier_key => $tier): ?>
                <div class="plan-card <?php echo esc_attr($tier_key === $subscription_tier ? 'current-plan' : ''); ?>" style="border-top: 3px solid <?php echo esc_attr($tier['color']); ?>">
                    <div class="plan-card-header-small">
                        <span class="plan-icon dashicons <?php echo esc_attr($tier['icon']); ?>" style="color: <?php echo esc_attr($tier['color']); ?>"></span>
                        <h3 class="plan-name"><?php echo esc_html($tier['name']); ?></h3>
                    </div>

                    <div class="plan-price"
                         data-monthly="<?php echo esc_attr($tier['monthlyPrice']); ?>"
                         data-yearly="<?php echo esc_attr($tier['yearlyPrice']); ?>"
                         data-period="<?php echo esc_attr($tier['period']); ?>">
                        <span class="price"><?php echo esc_html($tier['monthlyPrice']); ?></span>
                        <span class="period"><?php echo esc_html($tier['period']); ?></span>
                        <?php if (isset($tier['yearlySavings']) && $tier_key !== 'free'): ?>
                            <span class="yearly-savings" style="display: none;">
                                <span class="dashicons dashicons-tag"></span>
                                <?php /* translators: %s: Savings amount or description (e.g., "2 months free") */ ?>
                                <?php printf(esc_html__('Save %s', 'convertybot'), esc_html($tier['yearlySavings'])); ?>
                            </span>
                        <?php endif; ?>
                    </div>

                    <ul class="plan-features">
                        <?php foreach ($tier['features'] as $feature): ?>
                            <li>
                                <span class="dashicons dashicons-yes" style="color: <?php echo esc_attr($tier['color']); ?>"></span>
                                <?php echo esc_html($feature); ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>

                    <div class="plan-action">
                        <?php if ($tier_key === 'free'): ?>
                            <button class="button button-secondary" disabled>
                                <?php esc_html_e('Downgrade', 'convertybot'); ?>
                            </button>
                        <?php else: ?>
                            <button class="button button-primary upgrade-plan plan-action-button"
                                    data-tier="<?php echo esc_attr($tier_key); ?>"
                                    data-current-tier="<?php echo esc_attr($subscription_tier); ?>"
                                    data-current-period="<?php echo esc_attr($billing_period ?? 'monthly'); ?>"
                                    style="background: <?php echo esc_attr($tier['color']); ?>; border-color: <?php echo esc_attr($tier['color']); ?>">
                                <span class="dashicons dashicons-arrow-up-alt"></span>
                                <span class="button-text"><?php esc_html_e('Upgrade Now', 'convertybot'); ?></span>
                            </button>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>
    </div>

</div>

<!-- Modern Modal for Messages -->
<div id="subscription-modal" class="subscription-modal">
    <div class="modal-overlay"></div>
    <div class="modal-content">
        <div class="modal-icon">
            <span class="dashicons"></span>
        </div>
        <h3 class="modal-title"></h3>
        <p class="modal-message"></p>
        <div class="modal-plan-details"></div>
        <div class="modal-buttons">
            <button class="button button-cancel modal-cancel-btn"><?php esc_html_e('Cancel', 'convertybot'); ?></button>
            <button class="button button-confirm modal-confirm-btn"><?php esc_html_e('Confirm', 'convertybot'); ?></button>
        </div>
        <button class="modal-button button button-primary modal-ok-btn"><?php esc_html_e('OK', 'convertybot'); ?></button>
    </div>
</div>

<?php
// Styles are loaded via admin-subscription.css in class-admin.php enqueue
?>

<?php /* Inline styles removed - now loaded via wp_enqueue_style('convertybot-admin-subscription') */ ?>

<?php /* End of modal HTML - Script below handles modal behavior */ ?>

<?php
// Pass PHP data to external JavaScript via wp_add_inline_script
$subscription_config = array(
    'currentTier' => $subscription_tier,
    'apiUrl' => $api_url . '/v1/shops/upgrade',
    'ajaxUrl' => admin_url('admin-ajax.php'),
    'nonce' => wp_create_nonce('convertybot_subscription_nonce'),
    'adminNonce' => wp_create_nonce('convertybot_admin_nonce'),
    'strings' => array(
        'currentPlanLabel' => __('Current Plan:', 'convertybot'),
        'newPlanLabel' => __('New Plan:', 'convertybot'),
        'billingLabel' => __('Billing:', 'convertybot'),
        'priceLabel' => __('Price:', 'convertybot'),
        'copied' => __('Copied!', 'convertybot'),
        'error' => __('Error', 'convertybot'),
        'failedToCopyApiKey' => __('Failed to copy API key', 'convertybot'),
        'loading' => __('Loading...', 'convertybot'),
        'failedToOpenPortal' => __('Failed to open subscription portal. Please try again.', 'convertybot'),
        'unknownError' => __('Unknown error occurred', 'convertybot'),
        'currentPlan' => __('Current Plan', 'convertybot'),
        'upgradeNow' => __('Upgrade Now', 'convertybot'),
        'freeTrial' => __('Free Trial', 'convertybot'),
        'starter' => __('Starter', 'convertybot'),
        'professional' => __('Professional', 'convertybot'),
        'enterprise' => __('Enterprise', 'convertybot'),
        'processing' => __('Processing...', 'convertybot'),
        'success' => __('Success!', 'convertybot'),
        'subscriptionUpdated' => __('Your subscription has been updated successfully. The page will reload to show your new plan.', 'convertybot'),
        'unexpectedResponse' => __('Unexpected response from server', 'convertybot'),
        'failedToProcessUpgrade' => __('Failed to process upgrade. Please try again.', 'convertybot'),
        'cannotConnectToBackend' => __('Cannot connect to backend server. Please check if the server is running.', 'convertybot'),
        'httpError' => __('HTTP Error', 'convertybot'),
        'connectionError' => __('Connection Error', 'convertybot'),
        'checkBrowserConsole' => __('Please check the browser console for details.', 'convertybot'),
        'yearly' => __('Yearly', 'convertybot'),
        'monthly' => __('Monthly', 'convertybot'),
        'confirmDowngrade' => __('Confirm Downgrade', 'convertybot'),
        'downgradeWarning' => __('Are you sure you want to downgrade your subscription? You may lose access to some features.', 'convertybot'),
        'confirmUpgrade' => __('Confirm Upgrade', 'convertybot'),
        'upgradeConfirmMessage' => __('You are about to upgrade your subscription. Please confirm the details below.', 'convertybot')
    )
);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safely encoded JSON for script data
wp_add_inline_script(
    'convertybot-admin-subscription',
    'var convertyBotSubscription = ' . wp_json_encode($subscription_config) . ';',
    'before'
);
?>
