<?php
/**
 * Main Admin Dashboard Template (v2.3.3 — rebuilt for V3 data sources)
 *
 * Previously this page read from custom WP tables:
 *   - wp_convertybot_analytics
 *   - wp_convertybot_chat_sessions
 *   - wp_convertybot_generated_coupons
 *
 * Those tables are no longer populated in V3 — every chat + visitor +
 * coupon now lives in the backend Mongo store behind the API. So the old
 * dashboard always showed zeros even on shops with heavy traffic.
 *
 * This rewrite pulls from the cached /merchant/plan snapshot (same data
 * the Subscription page uses) for plan + usage + stats, and links out to
 * the dedicated Analytics / Conversations / Coupons pages for drill-down.
 */

if (!defined('ABSPATH')) exit;

$options = get_option('convertybot_options', array());

// Read the live plan snapshot (60s transient) populated by the Subscription
// page's /merchant/plan fetch or any recent admin AJAX call that touched it.
// Fail-open: if the snapshot is missing we render placeholders rather than
// failing the whole page.
$plan_snapshot = get_transient('convertybot_plan_snapshot');
$has_snapshot = is_array($plan_snapshot);

$plan_slug      = $has_snapshot && isset($plan_snapshot['plan'])            ? $plan_snapshot['plan'] : 'free_trial';
$plan_display   = $has_snapshot && isset($plan_snapshot['planDisplayName']) ? $plan_snapshot['planDisplayName']
                  : ucfirst(str_replace('_', ' ', (string) $plan_slug));
$status         = $has_snapshot && isset($plan_snapshot['status'])          ? strtolower((string) $plan_snapshot['status']) : '';
$is_active      = $has_snapshot && isset($plan_snapshot['isActive'])        ? (bool) $plan_snapshot['isActive'] : true;

$billing        = $has_snapshot && isset($plan_snapshot['billing']) && is_array($plan_snapshot['billing']) ? $plan_snapshot['billing'] : array();
$next_billing   = isset($billing['nextBillingDate']) ? $billing['nextBillingDate'] : (isset($billing['currentPeriodEnd']) ? $billing['currentPeriodEnd'] : null);
$interval       = isset($billing['interval']) ? $billing['interval'] : 'monthly';

$quota          = $has_snapshot && isset($plan_snapshot['quota']) && is_array($plan_snapshot['quota']) ? $plan_snapshot['quota'] : array();
$conv_used      = isset($quota['conversationsUsed'])     ? (int) $quota['conversationsUsed']     : 0;
$conv_limit     = array_key_exists('conversationsLimit', $quota) ? $quota['conversationsLimit']  : null;
$conv_extra     = isset($quota['extraConversations'])    ? (int) $quota['extraConversations']    : 0;
$vis_used       = isset($quota['visitorsUsed'])          ? (int) $quota['visitorsUsed']          : 0;
$vis_limit      = array_key_exists('visitorsLimit',      $quota) ? $quota['visitorsLimit']       : null;

$stats          = $has_snapshot && isset($plan_snapshot['stats']) && is_array($plan_snapshot['stats']) ? $plan_snapshot['stats'] : array();
$total_convs    = isset($stats['totalConversationsLifetime']) ? (int) $stats['totalConversationsLifetime'] : 0;
$total_revenue  = isset($stats['totalRevenueLifetime'])       ? (float) $stats['totalRevenueLifetime']    : 0.0;
$coupons_month  = isset($stats['couponsGeneratedThisMonth'])  ? (int) $stats['couponsGeneratedThisMonth'] : 0;

function cb_main_fmt_limit($limit) {
    if ($limit === null || $limit < 0) return __('Unlimited', 'convertybot');
    return number_format_i18n((int) $limit);
}
function cb_main_status_label($status) {
    switch ($status) {
        case 'active':    return __('Active', 'convertybot');
        case 'trialing':  return __('Trial', 'convertybot');
        case 'past_due':  return __('Past due', 'convertybot');
        case 'canceled':
        case 'cancelled': return __('Cancelled', 'convertybot');
        case 'expired':   return __('Expired', 'convertybot');
        default:          return $status ? ucfirst($status) : __('Unknown', 'convertybot');
    }
}
function cb_main_status_class($status) {
    if (in_array($status, array('active', 'trialing'), true)) return 'is-ok';
    if ($status === 'past_due') return 'is-warn';
    if (in_array($status, array('canceled', 'cancelled', 'expired'), true)) return 'is-bad';
    return '';
}

$conv_pct = ($conv_limit !== null && $conv_limit > 0) ? min(100, round(($conv_used / $conv_limit) * 100)) : null;
$vis_pct  = ($vis_limit  !== null && $vis_limit  > 0) ? min(100, round(($vis_used  / $vis_limit)  * 100)) : null;
?>

<div class="wrap convertybot-dashboard cb2-dashboard">
    <?php if (!empty($options['chatbot_enabled'])): ?>
    <?php else: ?>
        <div class="notice notice-warning">
            <p>
                <?php esc_html_e('Your chatbot is currently disabled.', 'convertybot'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-config')); ?>"><?php esc_html_e('Enable it here', 'convertybot'); ?></a>
            </p>
        </div>
    <?php endif; ?>

    <!-- ============================================================ -->
    <!-- Hero: plan + status + next billing                           -->
    <!-- ============================================================ -->
    <section class="cb2-dash-hero">
        <div class="cb2-dash-hero__left">
            <div class="cb2-dash-hero__eyebrow">
                <span class="dashicons dashicons-star-filled"></span>
                <?php esc_html_e('ConvertyBot Dashboard', 'convertybot'); ?>
            </div>
            <h1 class="cb2-dash-hero__plan"><?php echo esc_html($plan_display); ?></h1>
            <div class="cb2-dash-hero__pills">
                <span class="cb2-dash-pill <?php echo esc_attr(cb_main_status_class($status)); ?>">
                    <?php echo esc_html(cb_main_status_label($status ?: 'unknown')); ?>
                </span>
                <?php if ($interval): ?>
                    <span class="cb2-dash-pill">
                        <span class="dashicons dashicons-calendar-alt"></span>
                        <?php echo esc_html(strtoupper($interval === 'yearly' ? 'YR' : 'MO')); ?>
                    </span>
                <?php endif; ?>
                <?php if ($next_billing):
                    $t = strtotime($next_billing);
                    if ($t):
                        $days = max(0, (int) round(($t - time()) / 86400));
                ?>
                    <span class="cb2-dash-pill">
                        <span class="dashicons dashicons-clock"></span>
                        <?php
                        /* translators: %1$s: formatted date, %2$d: days remaining */
                        echo esc_html(sprintf(
                            __('Next billing: %1$s (%2$d days)', 'convertybot'),
                            date_i18n(get_option('date_format'), $t),
                            $days
                        ));
                        ?>
                    </span>
                <?php endif; endif; ?>
            </div>
        </div>
        <div class="cb2-dash-hero__right">
            <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>" class="button button-primary button-large">
                <span class="dashicons dashicons-admin-generic"></span>
                <?php esc_html_e('Manage subscription', 'convertybot'); ?>
            </a>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- Usage this cycle                                              -->
    <!-- ============================================================ -->
    <section class="cb2-dash-section">
        <h2 class="cb2-dash-section__title">
            <span class="dashicons dashicons-chart-bar"></span>
            <?php esc_html_e('Usage this cycle', 'convertybot'); ?>
        </h2>

        <div class="cb2-dash-grid cb2-dash-grid--usage">
            <div class="cb2-dash-card">
                <div class="cb2-dash-card__label">
                    <span class="dashicons dashicons-format-chat"></span>
                    <?php esc_html_e('Conversations', 'convertybot'); ?>
                </div>
                <div class="cb2-dash-card__value">
                    <strong><?php echo esc_html(number_format_i18n($conv_used)); ?></strong>
                    <span class="cb2-dash-card__of"> / <?php echo esc_html(cb_main_fmt_limit($conv_limit)); ?></span>
                </div>
                <?php if ($conv_pct !== null): ?>
                    <div class="cb2-dash-bar">
                        <div class="cb2-dash-bar__fill" style="width: <?php echo esc_attr($conv_pct); ?>%;"></div>
                    </div>
                    <div class="cb2-dash-card__foot"><?php echo esc_html($conv_pct); ?>% used</div>
                <?php endif; ?>
                <?php if ($conv_extra > 0): ?>
                    <div class="cb2-dash-card__extra">+<?php echo esc_html(number_format_i18n($conv_extra)); ?> <?php esc_html_e('from packs', 'convertybot'); ?></div>
                <?php endif; ?>
            </div>

            <div class="cb2-dash-card">
                <div class="cb2-dash-card__label">
                    <span class="dashicons dashicons-groups"></span>
                    <?php esc_html_e('Visitors analysed', 'convertybot'); ?>
                </div>
                <div class="cb2-dash-card__value">
                    <strong><?php echo esc_html(number_format_i18n($vis_used)); ?></strong>
                    <span class="cb2-dash-card__of"> / <?php echo esc_html(cb_main_fmt_limit($vis_limit)); ?></span>
                </div>
                <?php if ($vis_pct !== null): ?>
                    <div class="cb2-dash-bar">
                        <div class="cb2-dash-bar__fill" style="width: <?php echo esc_attr($vis_pct); ?>%;"></div>
                    </div>
                    <div class="cb2-dash-card__foot"><?php echo esc_html($vis_pct); ?>% used</div>
                <?php endif; ?>
            </div>

            <div class="cb2-dash-card">
                <div class="cb2-dash-card__label">
                    <span class="dashicons dashicons-tag"></span>
                    <?php esc_html_e('Coupons generated', 'convertybot'); ?>
                </div>
                <div class="cb2-dash-card__value">
                    <strong><?php echo esc_html(number_format_i18n($coupons_month)); ?></strong>
                    <span class="cb2-dash-card__of"> <?php esc_html_e('this month', 'convertybot'); ?></span>
                </div>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- Lifetime stats + quick actions                                -->
    <!-- ============================================================ -->
    <div class="cb2-dash-grid cb2-dash-grid--split">
        <section class="cb2-dash-section">
            <h2 class="cb2-dash-section__title">
                <span class="dashicons dashicons-chart-line"></span>
                <?php esc_html_e('All-time totals', 'convertybot'); ?>
            </h2>
            <div class="cb2-dash-grid cb2-dash-grid--stats">
                <div class="cb2-dash-stat">
                    <div class="cb2-dash-stat__value"><?php echo esc_html(number_format_i18n($total_convs)); ?></div>
                    <div class="cb2-dash-stat__label"><?php esc_html_e('Total conversations', 'convertybot'); ?></div>
                </div>
                <div class="cb2-dash-stat">
                    <div class="cb2-dash-stat__value">
                        <?php echo esc_html(wp_strip_all_tags(wc_price($total_revenue))); ?>
                    </div>
                    <div class="cb2-dash-stat__label"><?php esc_html_e('Revenue attributed', 'convertybot'); ?></div>
                </div>
            </div>
            <p class="cb2-dash-section__hint">
                <?php esc_html_e('Drill into performance trends, AI accuracy, and conversion funnels in the Analytics page.', 'convertybot'); ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-analytics')); ?>"><?php esc_html_e('Open Analytics →', 'convertybot'); ?></a>
            </p>
        </section>

        <section class="cb2-dash-section">
            <h2 class="cb2-dash-section__title">
                <span class="dashicons dashicons-admin-tools"></span>
                <?php esc_html_e('Quick actions', 'convertybot'); ?>
            </h2>
            <div class="cb2-dash-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-config')); ?>" class="cb2-dash-action">
                    <span class="dashicons dashicons-admin-settings"></span>
                    <?php esc_html_e('Configure chatbot', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-coupons')); ?>" class="cb2-dash-action">
                    <span class="dashicons dashicons-tickets"></span>
                    <?php esc_html_e('Coupon rules', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-conversations')); ?>" class="cb2-dash-action">
                    <span class="dashicons dashicons-format-chat"></span>
                    <?php esc_html_e('Conversations', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-visitor-journeys')); ?>" class="cb2-dash-action">
                    <span class="dashicons dashicons-location"></span>
                    <?php esc_html_e('Visitor journeys', 'convertybot'); ?>
                </a>
                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-integrations')); ?>" class="cb2-dash-action">
                    <span class="dashicons dashicons-share"></span>
                    <?php esc_html_e('Integrations', 'convertybot'); ?>
                </a>
                <?php $shop_url = function_exists('wc_get_page_id') ? get_permalink(wc_get_page_id('shop')) : home_url(); ?>
                <?php if ($shop_url): ?>
                <a href="<?php echo esc_url($shop_url); ?>" class="cb2-dash-action" target="_blank" rel="noopener">
                    <span class="dashicons dashicons-external"></span>
                    <?php esc_html_e('Test on storefront', 'convertybot'); ?>
                </a>
                <?php endif; ?>
            </div>
        </section>
    </div>

    <!-- ============================================================ -->
    <!-- System status                                                 -->
    <!-- ============================================================ -->
    <section class="cb2-dash-section">
        <h2 class="cb2-dash-section__title">
            <span class="dashicons dashicons-admin-generic"></span>
            <?php esc_html_e('System status', 'convertybot'); ?>
        </h2>
        <div class="cb2-dash-grid cb2-dash-grid--status">
            <div class="cb2-dash-status">
                <span class="cb2-dash-status__label"><?php esc_html_e('Chatbot', 'convertybot'); ?></span>
                <span class="cb2-dash-status__value <?php echo esc_attr(!empty($options['chatbot_enabled']) ? 'is-ok' : 'is-bad'); ?>">
                    <?php echo esc_html(!empty($options['chatbot_enabled']) ? __('Enabled', 'convertybot') : __('Disabled', 'convertybot')); ?>
                </span>
            </div>
            <div class="cb2-dash-status">
                <span class="cb2-dash-status__label"><?php esc_html_e('Subscription', 'convertybot'); ?></span>
                <span class="cb2-dash-status__value <?php echo esc_attr(cb_main_status_class($status)); ?>">
                    <?php echo esc_html(cb_main_status_label($status ?: 'unknown')); ?>
                </span>
            </div>
            <div class="cb2-dash-status">
                <span class="cb2-dash-status__label"><?php esc_html_e('Backend API', 'convertybot'); ?></span>
                <span class="cb2-dash-status__value <?php echo esc_attr($has_snapshot ? 'is-ok' : 'is-warn'); ?>">
                    <?php echo esc_html($has_snapshot ? __('Connected', 'convertybot') : __('Not reachable', 'convertybot')); ?>
                </span>
            </div>
            <div class="cb2-dash-status">
                <span class="cb2-dash-status__label"><?php esc_html_e('WooCommerce', 'convertybot'); ?></span>
                <span class="cb2-dash-status__value <?php echo esc_attr(class_exists('WooCommerce') ? 'is-ok' : 'is-warn'); ?>">
                    <?php echo esc_html(class_exists('WooCommerce') ? __('Active', 'convertybot') : __('Inactive', 'convertybot')); ?>
                </span>
            </div>
            <div class="cb2-dash-status">
                <span class="cb2-dash-status__label"><?php esc_html_e('Products synced', 'convertybot'); ?></span>
                <span class="cb2-dash-status__value">
                    <?php echo esc_html(number_format_i18n((int) wp_count_posts('product')->publish)); ?>
                </span>
            </div>
        </div>
    </section>
</div>

<style>
.cb2-dashboard { max-width: 1240px; }

.cb2-dash-hero {
    background: linear-gradient(135deg, #5b6cff 0%, #8b5cf6 55%, #ec4899 100%);
    color: #fff;
    border-radius: 16px;
    padding: 28px 32px;
    box-shadow: 0 12px 32px rgba(91, 108, 255, 0.22);
    margin: 20px 0;
    display: flex;
    align-items: center;
    justify-content: space-between;
    gap: 20px;
    flex-wrap: wrap;
}
.cb2-dash-hero__eyebrow {
    font-size: 11px;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    opacity: 0.85;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 4px;
}
.cb2-dash-hero__plan {
    color: #fff !important;
    margin: 0 0 10px 0;
    font-size: 32px;
    font-weight: 700;
    letter-spacing: -0.01em;
    line-height: 1.1;
}
.cb2-dash-hero__pills { display: flex; gap: 8px; flex-wrap: wrap; }
.cb2-dash-pill {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    background: rgba(255,255,255,0.18);
    color: #fff;
    font-size: 12px;
    font-weight: 600;
    padding: 5px 12px;
    border-radius: 9999px;
    backdrop-filter: blur(6px);
}
.cb2-dash-pill.is-ok   { background: rgba(52, 211, 153, 0.32); }
.cb2-dash-pill.is-warn { background: rgba(251, 191, 36, 0.34); }
.cb2-dash-pill.is-bad  { background: rgba(248, 113, 113, 0.38); }
.cb2-dash-pill .dashicons { font-size: 14px; width: 14px; height: 14px; line-height: 14px; }

.cb2-dash-hero__right .button {
    background: #fff;
    color: #3b5bff;
    border: 0;
    box-shadow: 0 4px 12px rgba(0,0,0,0.12);
}
.cb2-dash-hero__right .button .dashicons {
    font-size: 16px;
    width: 16px;
    height: 16px;
    line-height: 16px;
    margin-right: 4px;
    vertical-align: -2px;
}

.cb2-dash-section {
    background: #fff;
    border-radius: 12px;
    padding: 22px 24px;
    margin: 16px 0;
    box-shadow: 0 1px 3px rgba(15,23,42,0.06), 0 0 0 1px rgba(15,23,42,0.04);
}
.cb2-dash-section__title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 16px;
    font-weight: 700;
    color: #111827;
    margin: 0 0 14px 0;
}
.cb2-dash-section__title .dashicons { color: #3b5bff; }
.cb2-dash-section__hint {
    margin: 14px 0 0 0;
    color: #6b7280;
    font-size: 13px;
}
.cb2-dash-section__hint a { color: #3b5bff; font-weight: 600; text-decoration: none; }
.cb2-dash-section__hint a:hover { text-decoration: underline; }

.cb2-dash-grid {
    display: grid;
    gap: 14px;
}
.cb2-dash-grid--usage  { grid-template-columns: repeat(auto-fit, minmax(240px, 1fr)); }
.cb2-dash-grid--split  { grid-template-columns: repeat(auto-fit, minmax(320px, 1fr)); }
.cb2-dash-grid--stats  { grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)); }
.cb2-dash-grid--status { grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); }

.cb2-dash-card {
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 16px 18px;
}
.cb2-dash-card__label {
    display: inline-flex;
    align-items: center;
    gap: 6px;
    font-size: 11.5px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #3b5bff;
    margin-bottom: 8px;
}
.cb2-dash-card__label .dashicons { font-size: 16px; width: 16px; height: 16px; }
.cb2-dash-card__value { font-size: 24px; color: #111827; line-height: 1.1; }
.cb2-dash-card__value strong { font-size: 28px; font-weight: 700; }
.cb2-dash-card__of { color: #6b7280; font-size: 14px; font-weight: 500; }
.cb2-dash-card__foot { color: #6b7280; font-size: 11.5px; margin-top: 8px; }
.cb2-dash-card__extra {
    margin-top: 6px;
    display: inline-block;
    font-size: 11.5px;
    font-weight: 600;
    color: #f59e0b;
    background: #fef3c7;
    padding: 2px 8px;
    border-radius: 9999px;
}

.cb2-dash-bar {
    margin-top: 10px;
    height: 6px;
    background: #eef2ff;
    border-radius: 9999px;
    overflow: hidden;
}
.cb2-dash-bar__fill {
    height: 100%;
    background: linear-gradient(90deg, #3b5bff, #8b5cf6);
    border-radius: 9999px;
    transition: width 0.4s ease;
}

.cb2-dash-stat {
    text-align: center;
    padding: 16px 10px;
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
}
.cb2-dash-stat__value {
    font-size: 26px;
    font-weight: 700;
    color: #111827;
}
.cb2-dash-stat__label {
    font-size: 12px;
    color: #6b7280;
    margin-top: 4px;
}

.cb2-dash-actions {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(180px, 1fr));
    gap: 10px;
}
.cb2-dash-action {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    padding: 12px 14px;
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    color: #111827;
    font-weight: 600;
    font-size: 13.5px;
    text-decoration: none;
    transition: all 0.15s ease;
}
.cb2-dash-action:hover {
    background: #eef2ff;
    border-color: #c7d2fe;
    color: #3b5bff;
    transform: translateY(-1px);
}
.cb2-dash-action .dashicons { color: #3b5bff; }

.cb2-dash-status {
    display: flex;
    justify-content: space-between;
    align-items: center;
    padding: 12px 14px;
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
}
.cb2-dash-status__label { font-size: 12px; color: #6b7280; font-weight: 600; }
.cb2-dash-status__value {
    font-size: 13px;
    font-weight: 700;
    padding: 2px 10px;
    border-radius: 9999px;
    background: #f3f4f6;
    color: #374151;
}
.cb2-dash-status__value.is-ok   { background: #d1fae5; color: #065f46; }
.cb2-dash-status__value.is-warn { background: #fef3c7; color: #92400e; }
.cb2-dash-status__value.is-bad  { background: #fee2e2; color: #991b1b; }

@media (max-width: 640px) {
    .cb2-dash-hero { padding: 22px; }
    .cb2-dash-hero__plan { font-size: 24px; }
}
</style>
