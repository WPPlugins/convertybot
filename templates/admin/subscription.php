<?php
/**
 * Subscription & Billing Template (V2.1 — modern admin UI)
 *
 * Renders live plan data fetched from GET /api/merchant/plan.
 * Layout sections (all server-rendered shells; JS fills the dynamic bits):
 *   1. Status banner (past_due / expired)
 *   2. Hero current-plan card
 *   3. Usage dashboard (two progress cards + quick stats)
 *   4. Plans grid (monthly/annual toggle, 6 tiers, comparison matrix)
 *   5. Boost / packs section
 *   6. "What's new" collapsible changelog
 *   7. API configuration (kept from legacy template)
 *
 * All interactive rendering lives in assets/js/admin-subscription.js.
 *
 * @package convertybot
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
$api_key_encrypted = isset($options['api_key']) ? $options['api_key'] : '';
$shop_id = isset($options['shop_id']) ? $options['shop_id'] : '';

// Get plugin instance for API URL and decryption
$plugin_instance = function_exists('convertybot') ? convertybot() : null;
$api_url = '';
$api_key = '';

if ($plugin_instance) {
    if (method_exists($plugin_instance, 'get_api_url')) {
        $api_url = $plugin_instance->get_api_url();
    }
    if (method_exists($plugin_instance, 'decrypt_api_key')) {
        $api_key = $plugin_instance->decrypt_api_key($api_key_encrypted);
    } else {
        $api_key = $api_key_encrypted;
    }
}

// Stripe-redirect flash messages
$payment_success = isset($_GET['success']) && $_GET['success'] === 'true'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
$payment_cancelled = isset($_GET['cancelled']) && $_GET['cancelled'] === 'true'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

// Seed data for pre-JS render (best-effort synchronous fetch)
$seed_plan_slug = isset($options['subscription_tier']) ? $options['subscription_tier'] : 'free_trial';
$seed_status = isset($options['subscription_status']) ? $options['subscription_status'] : 'trial';
$api_fetch_error = '';

if ($api_key && $api_url) {
    $response = wp_remote_get($api_url . '/merchant/plan', array(
        'headers' => array(
            'X-API-Key' => $api_key,
            'Content-Type' => 'application/json',
        ),
        'timeout' => 8,
        'sslverify' => false,
    ));

    if (is_wp_error($response)) {
        $api_fetch_error = $response->get_error_message();
    } elseif (wp_remote_retrieve_response_code($response) === 200) {
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (is_array($body) && isset($body['plan'])) {
            $seed_plan_slug = isset($body['plan']['plan']) ? $body['plan']['plan'] : $seed_plan_slug;
            $seed_status = isset($body['plan']['status']) ? $body['plan']['status'] : $seed_status;
        }
    } else {
        $api_fetch_error = 'HTTP ' . wp_remote_retrieve_response_code($response);
    }
}

// Map seed status to alert banner (past_due / expired / cancelled only)
$alert_variant = '';
$alert_title = '';
$alert_message = '';
if ($seed_status === 'past_due') {
    $alert_variant = 'danger';
    $alert_title = __('Payment past due', 'convertybot');
    $alert_message = __('Your last invoice failed to charge. Update your payment method now to avoid service interruption.', 'convertybot');
} elseif ($seed_status === 'expired' || $seed_status === 'cancelled') {
    $alert_variant = 'warning';
    $alert_title = __('Subscription inactive', 'convertybot');
    $alert_message = __('Your plan is no longer active. Chat features are paused until you pick a new plan.', 'convertybot');
}
?>

<div class="wrap cb2-page" id="subscription-dashboard"
     data-seed-plan="<?php echo esc_attr($seed_plan_slug); ?>"
     data-seed-status="<?php echo esc_attr($seed_status); ?>">

    <?php if ($alert_variant !== ''): ?>
        <div class="cb2-alert cb2-alert--<?php echo esc_attr($alert_variant); ?>" role="alert">
            <span class="cb2-alert__icon dashicons <?php echo $alert_variant === 'danger' ? 'dashicons-warning' : 'dashicons-info'; ?>"></span>
            <div class="cb2-alert__body">
                <strong class="cb2-alert__title"><?php echo esc_html($alert_title); ?></strong>
                <p class="cb2-alert__text"><?php echo esc_html($alert_message); ?></p>
            </div>
            <button type="button" class="cb2-btn cb2-btn--primary cb-open-portal-btn">
                <?php esc_html_e('Update payment', 'convertybot'); ?>
            </button>
        </div>
    <?php endif; ?>

    <?php if ($payment_success): ?>
        <div class="cb2-flash cb2-flash--success is-dismissible">
            <span class="dashicons dashicons-yes-alt"></span>
            <div>
                <strong><?php esc_html_e('Payment successful', 'convertybot'); ?></strong>
                <span><?php esc_html_e('Your subscription has been updated. Changes show up within a minute.', 'convertybot'); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($payment_cancelled): ?>
        <div class="cb2-flash cb2-flash--warning is-dismissible">
            <span class="dashicons dashicons-info"></span>
            <div>
                <strong><?php esc_html_e('Payment cancelled', 'convertybot'); ?></strong>
                <span><?php esc_html_e('Your payment was cancelled. Try again whenever you are ready.', 'convertybot'); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <?php if ($api_fetch_error): ?>
        <div class="cb2-flash cb2-flash--error is-dismissible">
            <span class="dashicons dashicons-warning"></span>
            <div>
                <strong><?php esc_html_e('Backend unreachable', 'convertybot'); ?></strong>
                <?php /* translators: %s: API error message */ ?>
                <span><?php printf(esc_html__('Could not fetch live plan data (%s). Showing cached values.', 'convertybot'), esc_html($api_fetch_error)); ?></span>
            </div>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- 1. HERO / STATUS BAR — current-plan card                     -->
    <!-- ============================================================ -->
    <section class="cb2-hero" id="cb-hero" aria-labelledby="cb-hero-title">
        <div class="cb2-hero__loader cb-loading-state">
            <span class="spinner is-active"></span>
            <span><?php esc_html_e('Loading your plan…', 'convertybot'); ?></span>
        </div>
        <!-- JS populates the hero from /merchant/plan -->
    </section>

    <!-- ============================================================ -->
    <!-- 2. USAGE DASHBOARD — progress + quick stats                  -->
    <!-- ============================================================ -->
    <section class="cb2-section" aria-labelledby="cb-usage-title">
        <header class="cb2-section__head">
            <h2 class="cb2-section__title" id="cb-usage-title">
                <span class="dashicons dashicons-chart-bar"></span>
                <?php esc_html_e('Usage this cycle', 'convertybot'); ?>
            </h2>
            <p class="cb2-section__desc"><?php esc_html_e('Live conversation and visitor counts against your plan quota.', 'convertybot'); ?></p>
        </header>

        <div class="cb2-usage-grid" id="cb-usage-grid">
            <div class="cb-loading-state">
                <span class="spinner is-active"></span>
                <span><?php esc_html_e('Loading usage…', 'convertybot'); ?></span>
            </div>
        </div>

        <div class="cb2-quickstats" id="cb-quickstats" aria-live="polite"></div>
    </section>

    <!-- ============================================================ -->
    <!-- 3. PLANS GRID — monthly/annual toggle + 6 tiers              -->
    <!-- ============================================================ -->
    <section class="cb2-section cb2-section--plans" aria-labelledby="cb-plans-title">
        <header class="cb2-section__head cb2-section__head--split">
            <div>
                <h2 class="cb2-section__title" id="cb-plans-title">
                    <span class="dashicons dashicons-cart"></span>
                    <?php esc_html_e('Plans', 'convertybot'); ?>
                </h2>
                <p class="cb2-section__desc">
                    <?php esc_html_e('Pick the tier that fits your traffic. Annual billing saves 20% — two months free.', 'convertybot'); ?>
                </p>
            </div>

            <!-- Segmented monthly/annual toggle -->
            <div class="cb2-segmented" role="tablist" aria-label="<?php esc_attr_e('Billing period', 'convertybot'); ?>">
                <button type="button" class="cb2-segmented__opt is-active" data-period="monthly" role="tab" aria-selected="true">
                    <?php esc_html_e('Monthly', 'convertybot'); ?>
                </button>
                <button type="button" class="cb2-segmented__opt" data-period="yearly" role="tab" aria-selected="false">
                    <?php esc_html_e('Yearly', 'convertybot'); ?>
                    <span class="cb2-segmented__badge"><?php esc_html_e('−20%', 'convertybot'); ?></span>
                </button>
                <!-- Hidden checkbox retained for JS backwards compat -->
                <input type="checkbox" id="cb-billing-period-toggle" class="cb2-visually-hidden" aria-hidden="true">
            </div>
        </header>

        <div class="cb2-plans-grid" id="cb-plans-grid">
            <div class="cb-loading-state">
                <span class="spinner is-active"></span>
                <span><?php esc_html_e('Loading plans…', 'convertybot'); ?></span>
            </div>
        </div>

        <!-- Collapsible comparison matrix -->
        <details class="cb2-matrix" id="cb-matrix">
            <summary class="cb2-matrix__summary">
                <span class="dashicons dashicons-list-view"></span>
                <?php esc_html_e('See full feature comparison', 'convertybot'); ?>
                <span class="cb2-matrix__chevron dashicons dashicons-arrow-down-alt2"></span>
            </summary>
            <div class="cb2-matrix__body" id="cb-matrix-body">
                <!-- JS fills comparison table -->
            </div>
        </details>
    </section>

    <!-- ============================================================ -->
    <!-- 4. BOOST / PACKS — alt-colored block                          -->
    <!-- ============================================================ -->
    <section class="cb2-section cb2-section--boost" aria-labelledby="cb-packs-title">
        <header class="cb2-section__head cb2-section__head--boost">
            <h2 class="cb2-section__title" id="cb-packs-title">
                <span class="dashicons dashicons-plus-alt"></span>
                <?php esc_html_e('Run out of conversations? Top up in seconds.', 'convertybot'); ?>
            </h2>
            <p class="cb2-section__desc">
                <?php esc_html_e('One-time packs that never expire. They roll over and stack on top of your monthly quota.', 'convertybot'); ?>
            </p>
        </header>

        <div class="cb2-packs-grid" id="cb-packs-grid">
            <div class="cb-loading-state">
                <span class="spinner is-active"></span>
                <span><?php esc_html_e('Loading packs…', 'convertybot'); ?></span>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- 5. WHAT'S NEW (optional, collapsed)                          -->
    <!-- ============================================================ -->
    <section class="cb2-section cb2-section--whatsnew" aria-labelledby="cb-whatsnew-title">
        <details class="cb2-whatsnew">
            <summary class="cb2-whatsnew__summary">
                <span class="dashicons dashicons-megaphone"></span>
                <span class="cb2-whatsnew__title" id="cb-whatsnew-title"><?php esc_html_e("What's new in ConvertyBot v2", 'convertybot'); ?></span>
                <span class="cb2-whatsnew__badge"><?php esc_html_e('Latest', 'convertybot'); ?></span>
                <span class="cb2-matrix__chevron dashicons dashicons-arrow-down-alt2"></span>
            </summary>
            <ul class="cb2-whatsnew__list" id="cb-whatsnew-list">
                <!-- JS populates from hardcoded changelog -->
            </ul>
        </details>
    </section>

    <?php /* v2.3.3 — API configuration block removed from the subscription
              page. All API/credentials UX now lives on the Configuration →
              Developer tab (single source of truth). Hidden inputs below are
              kept because legacy AJAX flows (`#register-result`, `#api-key-field`,
              `#api-url-field`) target them by ID from admin-subscription.js. */ ?>
    <input type="hidden" id="api-key-field" value="<?php echo esc_attr($api_key); ?>" />
    <input type="hidden" id="api-url-field" value="<?php echo esc_attr($api_url); ?>" />
    <span id="register-result" class="cb2-api__result" aria-live="polite" style="display:none"></span>

</div>

<!-- Generic status modal -->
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
/**
 * Expose config + i18n to JS.
 */
$subscription_config = array(
    'ajaxUrl'        => admin_url('admin-ajax.php'),
    'nonce'          => wp_create_nonce('convertybot_subscription_nonce'),
    'adminNonce'     => wp_create_nonce('convertybot_admin_nonce'),
    'seedPlan'       => $seed_plan_slug,
    'seedStatus'     => $seed_status,
    'successUrl'     => add_query_arg('success', 'true', admin_url('admin.php?page=convertybot-subscription')),
    'cancelUrl'      => add_query_arg('cancelled', 'true', admin_url('admin.php?page=convertybot-subscription')),
    'returnUrl'      => admin_url('admin.php?page=convertybot-subscription'),

    // Static fallback catalogue (used when /plan returns no catalogue field).
    // v2.3.2 — every tier now includes `features` + `proactiveStrategies` +
    // `limits` so the grid AND the feature-comparison matrix render real
    // data even when the backend is unreachable. Must stay aligned with
    // api/src/config/plans.ts PLAN_CONFIG.
    'fallbackCatalogue' => array(
        array(
            'slug' => 'free_trial', 'name' => 'Free Trial', 'monthly' => 0, 'yearly' => 0,
            'color' => '#64748b', 'highlight' => false,
            'bullets' => array(
                __('100 conversations / 14 days', 'convertybot'),
                __('Unlimited visitors analysed', 'convertybot'),
                __('Ghost strategy only', 'convertybot'),
                __('Email support', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => false, 'analytics' => false, 'ab_testing' => false,
                'custom_branding' => false, 'export' => false, 'api_access' => false,
                'multi_site' => false, 'white_label' => false, 'convertybot_branding_removal' => false,
            ),
            'proactiveStrategies' => array('ghost'),
            'limits' => array('conversationsPerMonth' => 100, 'visitorsPerMonth' => null),
        ),
        array(
            'slug' => 'starter', 'name' => 'Starter', 'monthly' => 19, 'yearly' => 182,
            'color' => '#0ea5e9', 'highlight' => false,
            'bullets' => array(
                __('250 conversations / month', 'convertybot'),
                __('5,000 visitors analysed', 'convertybot'),
                __('Ghost + Host strategies', 'convertybot'),
                __('Basic analytics', 'convertybot'),
                __('Email support', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => true, 'analytics' => true, 'ab_testing' => false,
                'custom_branding' => false, 'export' => false, 'api_access' => false,
                'multi_site' => false, 'white_label' => false, 'convertybot_branding_removal' => false,
            ),
            'proactiveStrategies' => array('ghost', 'host'),
            'limits' => array('conversationsPerMonth' => 250, 'visitorsPerMonth' => 5000),
        ),
        array(
            'slug' => 'growth', 'name' => 'Growth', 'monthly' => 49, 'yearly' => 470,
            'color' => '#3b5bff', 'highlight' => true,
            'bullets' => array(
                __('1,500 conversations / month', 'convertybot'),
                __('20,000 visitors analysed', 'convertybot'),
                __('5 proactive strategies', 'convertybot'),
                __('AI smart coupons', 'convertybot'),
                __('Advanced analytics', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => true, 'analytics' => true, 'ab_testing' => false,
                'custom_branding' => true, 'export' => false, 'api_access' => false,
                'multi_site' => false, 'white_label' => false, 'convertybot_branding_removal' => false,
            ),
            'proactiveStrategies' => array('ghost', 'host', 'guide', 'advisor', 'closer'),
            'limits' => array('conversationsPerMonth' => 1500, 'visitorsPerMonth' => 20000),
        ),
        array(
            'slug' => 'pro', 'name' => 'Pro', 'monthly' => 99, 'yearly' => 950,
            'color' => '#10b981', 'highlight' => false,
            'bullets' => array(
                __('5,000 conversations / month', 'convertybot'),
                __('50,000 visitors analysed', 'convertybot'),
                __('All 7 proactive strategies', 'convertybot'),
                __('A/B testing + CSV export', 'convertybot'),
                __('Priority support', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => true, 'analytics' => true, 'ab_testing' => true,
                'custom_branding' => true, 'export' => true, 'api_access' => false,
                'multi_site' => false, 'white_label' => false, 'convertybot_branding_removal' => true,
            ),
            'proactiveStrategies' => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
            'limits' => array('conversationsPerMonth' => 5000, 'visitorsPerMonth' => 50000),
        ),
        array(
            'slug' => 'business', 'name' => 'Business', 'monthly' => 199, 'yearly' => 1910,
            'color' => '#8b5cf6', 'highlight' => false,
            'bullets' => array(
                __('10,000 conversations / month', 'convertybot'),
                __('100,000 visitors analysed', 'convertybot'),
                __('Custom branding + API access', 'convertybot'),
                __('Multi-site support', 'convertybot'),
                __('Dedicated account manager', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => true, 'analytics' => true, 'ab_testing' => true,
                'custom_branding' => true, 'export' => true, 'api_access' => true,
                'multi_site' => true, 'white_label' => true, 'convertybot_branding_removal' => true,
            ),
            'proactiveStrategies' => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
            'limits' => array('conversationsPerMonth' => 10000, 'visitorsPerMonth' => 100000),
        ),
        array(
            'slug' => 'enterprise', 'name' => 'Enterprise', 'monthly' => null, 'yearly' => null,
            'color' => '#ef4444', 'highlight' => false, 'custom' => true,
            'bullets' => array(
                __('Unlimited conversations', 'convertybot'),
                __('White-label deployment', 'convertybot'),
                __('Dedicated infrastructure + SLA', 'convertybot'),
                __('Custom integrations', 'convertybot'),
                __('24/7 phone support', 'convertybot'),
            ),
            'features' => array(
                'smart_coupons' => true, 'analytics' => true, 'ab_testing' => true,
                'custom_branding' => true, 'export' => true, 'api_access' => true,
                'multi_site' => true, 'white_label' => true, 'convertybot_branding_removal' => true,
            ),
            'proactiveStrategies' => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
            'limits' => array('conversationsPerMonth' => null, 'visitorsPerMonth' => null),
        ),
    ),
    'fallbackPacks' => array(
        array('slug' => 'pack_100',  'name' => '100 conversations',   'price' => 5,  'conversations' => 100),
        array('slug' => 'pack_500',  'name' => '500 conversations',   'price' => 20, 'conversations' => 500),
        array('slug' => 'pack_1000', 'name' => '1,000 conversations', 'price' => 35, 'conversations' => 1000),
    ),

    'featureLabels' => array(
        'smart_coupons'                 => __('AI smart coupons',         'convertybot'),
        'analytics'                     => __('Advanced analytics',       'convertybot'),
        'ab_testing'                    => __('A/B testing',              'convertybot'),
        'custom_branding'               => __('Custom branding',          'convertybot'),
        'export'                        => __('Data export (CSV / JSON)', 'convertybot'),
        'api_access'                    => __('Public API access',        'convertybot'),
        'multi_site'                    => __('Multi-site support',       'convertybot'),
        'white_label'                   => __('White-label',              'convertybot'),
        'convertybot_branding_removal'  => __('Remove "Powered by" badge','convertybot'),
    ),

    'strategyLabels' => array(
        'ghost'   => __('Ghost — silent, reactive only',      'convertybot'),
        'host'    => __('Host — warm greeting on arrival',    'convertybot'),
        'guide'   => __('Guide — contextual nudges',          'convertybot'),
        'advisor' => __('Advisor — proactive consultant',     'convertybot'),
        'hunter'  => __('Hunter — aggressive conversion',     'convertybot'),
        'closer'  => __('Closer — cart-abandonment recovery', 'convertybot'),
        'blitz'   => __('Blitz — maximum engagement',         'convertybot'),
    ),

    // Hardcoded changelog shown in "What's new" card
    'changelog' => array(
        array(
            'version' => '2.1.0',
            'date'    => '2026-04-17',
            'title'   => __('Modernized subscription dashboard', 'convertybot'),
            'notes'   => array(
                __('Brand-new hero card with live status pill and billing date', 'convertybot'),
                __('Smarter usage bars with green → amber → red transitions', 'convertybot'),
                __('Annual/monthly segmented toggle with savings badge', 'convertybot'),
                __('Top-up packs block with price-per-conversation math', 'convertybot'),
            ),
        ),
        array(
            'version' => '2.0.0',
            'date'    => '2026-03-01',
            'title'   => __('Six-tier pricing & proactive strategies', 'convertybot'),
            'notes'   => array(
                __('New tiers: Free Trial, Starter, Growth, Pro, Business, Enterprise', 'convertybot'),
                __('Seven proactive strategies: Ghost, Host, Guide, Advisor, Hunter, Closer, Blitz', 'convertybot'),
                __('Backend-driven feature flags and per-plan quota enforcement', 'convertybot'),
            ),
        ),
    ),

    'strings' => array(
        'loading'                => __('Loading…', 'convertybot'),
        'processing'             => __('Processing…', 'convertybot'),
        'error'                  => __('Error', 'convertybot'),
        'success'                => __('Success!', 'convertybot'),
        'currentPlan'            => __('Current plan', 'convertybot'),
        'upgrade'                => __('Upgrade', 'convertybot'),
        'downgrade'              => __('Downgrade', 'convertybot'),
        'contactSales'           => __('Contact sales', 'convertybot'),
        'buyNow'                 => __('Buy now', 'convertybot'),
        'manageBilling'          => __('Manage billing', 'convertybot'),
        'perMonth'               => __('/mo', 'convertybot'),
        'perYear'                => __('/yr', 'convertybot'),
        'billedAnnually'         => __('billed annually', 'convertybot'),
        'monthlySavingsNote'     => __('Save %s per year', 'convertybot'),
        'customPricing'          => __('Custom', 'convertybot'),
        'conversations'          => __('Conversations', 'convertybot'),
        'visitors'               => __('Visitors analysed', 'convertybot'),
        'packsAddendum'          => __('+%s from packs', 'convertybot'),
        'unlimited'              => __('Unlimited', 'convertybot'),
        'resetsIn'               => __('Resets in %s', 'convertybot'),
        'resetsToday'            => __('Resets today', 'convertybot'),
        'trialEndsIn'            => __('Trial ends in %s', 'convertybot'),
        'nextBilling'            => __('Next billing', 'convertybot'),
        'currentPeriod'          => __('Current period started', 'convertybot'),
        'currentPeriodEnds'      => __('Current period ends', 'convertybot'),
        'recommended'            => __('Recommended', 'convertybot'),
        'mostPopular'            => __('Most popular', 'convertybot'),
        'requiresUpgrade'        => __('Requires upgrade', 'convertybot'),
        'perConversation'        => __('%s / conversation', 'convertybot'),
        'conversationsSuffix'    => __('conversations', 'convertybot'),
        'copied'                 => __('Copied!', 'convertybot'),
        'failedToCopyApiKey'     => __('Failed to copy API key.', 'convertybot'),
        'failedToLoadPlan'       => __('Failed to load plan details.', 'convertybot'),
        'failedToOpenPortal'     => __('Failed to open the billing portal.', 'convertybot'),
        'failedToCheckout'       => __('Failed to start checkout.', 'convertybot'),
        'totalConversations'     => __('Total conversations', 'convertybot'),
        'couponsThisMonth'       => __('Coupons generated this month', 'convertybot'),
        'conversionsThisMonth'   => __('Conversions this month', 'convertybot'),
        'days'                   => __('days', 'convertybot'),
        'statusActive'           => __('Active', 'convertybot'),
        'statusTrialing'         => __('Trialing', 'convertybot'),
        'statusPastDue'          => __('Past due', 'convertybot'),
        'statusExpired'          => __('Expired', 'convertybot'),
        'statusCancelled'        => __('Cancelled', 'convertybot'),
        'featureMatrixTitle'     => __('Feature comparison', 'convertybot'),
    ),
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safely encoded JSON for script data
wp_add_inline_script(
    'convertybot-admin-subscription',
    'var convertyBotSubscription = ' . wp_json_encode($subscription_config) . ';',
    'before'
);
?>
