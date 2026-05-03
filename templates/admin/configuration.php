<?php
/**
 * Configuration Page Template (V2.1.1 — modern admin UI)
 *
 * Tabbed card-based settings page styled with the cb2-* design language
 * shared with subscription.php. The form ID (#config-form), submit button,
 * field names, and nonce remain identical so the legacy AJAX handler in
 * admin.js (saveConfigurationSettings) continues to work unmodified.
 *
 * Tabs:
 *   1. appearance        — colors, position, avatar, branding (plan-gated)
 *   2. voice             — chatbot name, persona, greeting, emojis
 *   3. strategies        — existing 7-toggle picker (Ghost → Blitz)
 *   4. behavior          — session timeout, history, persistence, reactions, sounds
 *   5. advanced          — engagement fallback, consent banner, debug, API access (Business+)
 *
 * @package convertybot
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());

// v2.3.3 — read the LIVE plan from the cached `/merchant/plan` snapshot
// transient first. The legacy `$options['subscription_tier']` is set to
// 'free_trial' at install and never updated when Stripe (or the support
// backend) changes the plan, so server-rendered plan-gated UI was stuck
// showing Free-Trial's empty feature set even on Business shops. The
// snapshot is refreshed by ajax_get_plan + has a 60-second TTL, so this
// is always within ≤60s of the real state.
$plan_snapshot = get_transient('convertybot_plan_snapshot');
$snapshot_plan = is_array($plan_snapshot) && isset($plan_snapshot['plan']) ? $plan_snapshot['plan'] : '';
$current_plan = $snapshot_plan ?: (isset($options['subscription_tier']) ? $options['subscription_tier'] : 'free_trial');

// Read features directly from the snapshot when present (it's the
// authoritative list — same one the backend `requireFeature` middleware
// checks against). Fall back to the static plan→features map if the
// snapshot is missing entirely.
$static_plan_features = array(
    'free_trial' => array(),
    'starter'    => array(),
    'growth'     => array('custom_branding'),
    'pro'        => array('custom_branding', 'convertybot_branding_removal'),
    'business'   => array('custom_branding', 'convertybot_branding_removal', 'white_label', 'api_access'),
    'enterprise' => array('custom_branding', 'convertybot_branding_removal', 'white_label', 'api_access'),
);
if (is_array($plan_snapshot) && isset($plan_snapshot['features']) && is_array($plan_snapshot['features'])) {
    $enabled_features = array();
    foreach ($plan_snapshot['features'] as $feat => $on) {
        if ($on) $enabled_features[] = $feat;
    }
} else {
    $enabled_features = isset($static_plan_features[$current_plan]) ? $static_plan_features[$current_plan] : array();
}

$has_custom_branding   = in_array('custom_branding', $enabled_features, true);
$has_branding_removal  = in_array('convertybot_branding_removal', $enabled_features, true);
$has_white_label       = in_array('white_label', $enabled_features, true);
$has_api_access        = in_array('api_access', $enabled_features, true);

// Strategy data (kept identical to legacy block — only the wrapper changes).
$strategies = array(
    'ghost' => array(
        'name'        => __('Ghost', 'convertybot'),
        'emoji'       => '👻',
        'color'       => '#94a3b8',
        'tagline'     => __('Silent & invisible', 'convertybot'),
        'description' => __('Pure reactive mode — the chatbot waits for the visitor to open it. Zero proactive actions. Included on every plan.', 'convertybot'),
    ),
    'host' => array(
        'name'        => __('Host', 'convertybot'),
        'emoji'       => '🤝',
        'color'       => '#60a5fa',
        'tagline'     => __('Warm welcome', 'convertybot'),
        'description' => __('Greets new visitors with a friendly hello and an online indicator. Ideal for first impressions without being pushy.', 'convertybot'),
    ),
    'guide' => array(
        'name'        => __('Guide', 'convertybot'),
        'emoji'       => '🧭',
        'color'       => '#34d399',
        'tagline'     => __('Contextual nudges', 'convertybot'),
        'description' => __('Fires one timed teaser bubble with a context-aware suggestion (product / category / cart).', 'convertybot'),
    ),
    'advisor' => array(
        'name'        => __('Advisor', 'convertybot'),
        'emoji'       => '💼',
        'color'       => '#a78bfa',
        'tagline'     => __('Proactive consultant', 'convertybot'),
        'description' => __('Auto-opens after a dwell threshold with a consultative tone. Great for considered purchases.', 'convertybot'),
    ),
    'hunter' => array(
        'name'        => __('Hunter', 'convertybot'),
        'emoji'       => '🎯',
        'color'       => '#f97316',
        'tagline'     => __('Aggressive conversion', 'convertybot'),
        'description' => __('Opens fast, follows up, and uses exit overlays with offers. For flash sales and high-intent traffic.', 'convertybot'),
    ),
    'closer' => array(
        'name'        => __('Closer', 'convertybot'),
        'emoji'       => '🛒',
        'color'       => '#f59e0b',
        'tagline'     => __('Cart-abandonment recovery', 'convertybot'),
        'description' => __('Targets carts older than N minutes with an incentive. Drives checkout completion.', 'convertybot'),
    ),
    'blitz' => array(
        'name'        => __('Blitz', 'convertybot'),
        'emoji'       => '⚡',
        'color'       => '#ef4444',
        'tagline'     => __('Maximum engagement', 'convertybot'),
        'description' => __('Opens immediately, rapid messages, re-opens on exit. Use sparingly on high-stakes pages only.', 'convertybot'),
    ),
);

// Plan → strategies map (mirrors backend defaults; the real list is authoritative via /api/merchant/plan).
$plan_strategies = array(
    'free_trial' => array('ghost'),
    'starter'    => array('ghost', 'host'),
    'growth'     => array('ghost', 'host', 'guide', 'advisor', 'closer'),
    'pro'        => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
    'business'   => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
    'enterprise' => array('ghost', 'host', 'guide', 'advisor', 'hunter', 'closer', 'blitz'),
);

$allowed_strategies = isset($plan_strategies[$current_plan]) ? $plan_strategies[$current_plan] : array('ghost');
$enabled_strategies = isset($options['enabled_strategies']) && is_array($options['enabled_strategies'])
    ? $options['enabled_strategies']
    : $allowed_strategies;

$show_on_pages = isset($options['show_on_pages']) && is_array($options['show_on_pages'])
    ? $options['show_on_pages']
    : array('shop', 'product', 'cart');
$page_options = array(
    'shop'     => __('Shop page', 'convertybot'),
    'product'  => __('Product pages', 'convertybot'),
    'cart'     => __('Cart page', 'convertybot'),
    'checkout' => __('Checkout page', 'convertybot'),
    'account'  => __('Account pages', 'convertybot'),
    'all'      => __('All pages', 'convertybot'),
);

$default_welcome = sprintf(
    /* translators: %s: chatbot name */
    __("Hi there! I'm %s, your personal shopping assistant. How can I help you find the perfect product today?", 'convertybot'),
    isset($options['chatbot_name']) ? $options['chatbot_name'] : 'Gabriel'
);

/**
 * Helper: render a "Pro" / "Business+" lock badge for plan-gated controls.
 *
 * @param string $tier Plan name (e.g. "Pro", "Business+").
 */
$render_lock_badge = function ($tier) {
    return '<span class="cb2-lock-badge"><span class="dashicons dashicons-lock"></span>'
        . sprintf(
            /* translators: %s: required plan tier */
            esc_html__('Upgrade to %s', 'convertybot'),
            esc_html($tier)
        )
        . '</span>';
};
?>

<div class="wrap cb2-page cb2-config-page" id="convertybot-configuration"
     data-seed-plan="<?php echo esc_attr($current_plan); ?>"
     data-feature-custom-branding="<?php echo $has_custom_branding ? '1' : '0'; ?>"
     data-feature-branding-removal="<?php echo $has_branding_removal ? '1' : '0'; ?>"
     data-feature-white-label="<?php echo $has_white_label ? '1' : '0'; ?>"
     data-feature-api-access="<?php echo $has_api_access ? '1' : '0'; ?>">

    <!-- ============================================================ -->
    <!-- HERO HEADER                                                   -->
    <!-- ============================================================ -->
    <section class="cb2-hero cb2-hero--compact" aria-labelledby="cb-config-hero-title">
        <div class="cb2-hero__compact-grid">
            <div>
                <span class="cb2-hero__eyebrow">
                    <span class="dashicons dashicons-admin-settings"></span>
                    <?php esc_html_e('Chatbot configuration', 'convertybot'); ?>
                </span>
                <h1 class="cb2-hero__plan-name" id="cb-config-hero-title">
                    <?php esc_html_e('Tune ConvertyBot to your brand', 'convertybot'); ?>
                </h1>
                <p class="cb2-hero__subtitle">
                    <?php esc_html_e('Appearance, voice, proactive playbooks and conversation behavior — all in one place. Changes save instantly to your store.', 'convertybot'); ?>
                </p>
            </div>
            <div class="cb2-hero__actions">
                <span class="cb2-pill" id="cb-config-plan-pill">
                    <span class="cb2-hero__tier-chip-dot"></span>
                    <span class="cb2-config-plan-label"><?php echo esc_html(ucfirst(str_replace('_', ' ', $current_plan))); ?></span>
                </span>
            </div>
        </div>
    </section>

    <!-- ============================================================ -->
    <!-- TAB NAVIGATION                                                -->
    <!-- ============================================================ -->
    <nav class="cb2-tabs" role="tablist" aria-label="<?php esc_attr_e('Configuration sections', 'convertybot'); ?>">
        <button type="button"
                role="tab"
                id="cb-tab-appearance"
                class="cb2-tab is-active"
                aria-selected="true"
                aria-controls="cb-panel-appearance"
                data-tab="appearance">
            <span class="dashicons dashicons-art"></span>
            <?php esc_html_e('Appearance', 'convertybot'); ?>
        </button>
        <button type="button"
                role="tab"
                id="cb-tab-voice"
                class="cb2-tab"
                aria-selected="false"
                aria-controls="cb-panel-voice"
                data-tab="voice"
                tabindex="-1">
            <span class="dashicons dashicons-microphone"></span>
            <?php esc_html_e('Voice & persona', 'convertybot'); ?>
        </button>
        <button type="button"
                role="tab"
                id="cb-tab-strategies"
                class="cb2-tab"
                aria-selected="false"
                aria-controls="cb-panel-strategies"
                data-tab="strategies"
                tabindex="-1">
            <span class="dashicons dashicons-chart-line"></span>
            <?php esc_html_e('Proactive strategies', 'convertybot'); ?>
        </button>
        <button type="button"
                role="tab"
                id="cb-tab-behavior"
                class="cb2-tab"
                aria-selected="false"
                aria-controls="cb-panel-behavior"
                data-tab="behavior"
                tabindex="-1">
            <span class="dashicons dashicons-format-chat"></span>
            <?php esc_html_e('Conversation behavior', 'convertybot'); ?>
        </button>
        <button type="button"
                role="tab"
                id="cb-tab-advanced"
                class="cb2-tab"
                aria-selected="false"
                aria-controls="cb-panel-advanced"
                data-tab="advanced"
                tabindex="-1">
            <span class="dashicons dashicons-admin-tools"></span>
            <?php esc_html_e('Advanced', 'convertybot'); ?>
        </button>
        <?php /* v2.3.3 — Developer tab. New, last position so the onboarding
                  tour (which only spotlights the first 5 tabs) keeps working
                  unchanged. Shows API credentials + integration examples. */ ?>
        <button type="button"
                role="tab"
                id="cb-tab-developer"
                class="cb2-tab"
                aria-selected="false"
                aria-controls="cb-panel-developer"
                data-tab="developer"
                tabindex="-1">
            <span class="dashicons dashicons-editor-code"></span>
            <?php esc_html_e('Developer', 'convertybot'); ?>
        </button>
    </nav>

    <!-- ============================================================ -->
    <!-- FORM (preserved ID + nonce so legacy admin.js handler works)  -->
    <!-- ============================================================ -->
    <form id="config-form" method="post" action="" class="cb2-config-form">
        <?php /* v2.3.3 — single form-level marker. Tells the save handler "this
                  POST contains every boolean checkbox in the config form, so
                  treat absence as `false` and presence as `true` consistently
                  across all of them." Without this, the handler can't tell a
                  legitimately-unchecked checkbox apart from a partial form
                  POST that simply didn't render the field. See
                  class-admin.php::ajax_save_settings. */ ?>
        <input type="hidden" name="convertybot_form_complete" value="1">
        <?php wp_nonce_field('convertybot_admin_nonce', 'nonce'); ?>

        <!-- ===================== APPEARANCE ===================== -->
        <section id="cb-panel-appearance"
                 role="tabpanel"
                 aria-labelledby="cb-tab-appearance"
                 class="cb2-card cb2-panel is-active"
                 data-panel="appearance">
            <header class="cb2-card__head">
                <div>
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-art"></span>
                        <?php esc_html_e('Appearance', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Match the chatbot to your brand — colors, position and welcome copy.', 'convertybot'); ?>
                    </p>
                </div>
            </header>

            <div class="cb2-card__body">
                <div class="cb2-grid cb2-grid--two">
                    <div class="cb2-field">
                        <label class="cb2-field__label" for="background_color"><?php esc_html_e('Background color', 'convertybot'); ?></label>
                        <input type="color" id="background_color" name="background_color"
                               value="<?php echo esc_attr(isset($options['background_color']) ? $options['background_color'] : '#ffffff'); ?>"
                               class="cb2-field__color">
                        <p class="cb2-field__hint"><?php esc_html_e('Background of the chat window body.', 'convertybot'); ?></p>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="secondary_color"><?php esc_html_e('Primary color', 'convertybot'); ?></label>
                        <input type="color" id="secondary_color" name="secondary_color"
                               value="<?php echo esc_attr(isset($options['secondary_color']) ? $options['secondary_color'] : '#667eea'); ?>"
                               class="cb2-field__color">
                        <p class="cb2-field__hint"><?php esc_html_e('Buttons, headers and outgoing messages. Default: #667eea.', 'convertybot'); ?></p>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="accent_color"><?php esc_html_e('Accent color', 'convertybot'); ?></label>
                        <input type="color" id="accent_color" name="accent_color"
                               value="<?php echo esc_attr(isset($options['accent_color']) ? $options['accent_color'] : '#764ba2'); ?>"
                               class="cb2-field__color">
                        <p class="cb2-field__hint"><?php esc_html_e('Gradient end-stop. Default: #764ba2.', 'convertybot'); ?></p>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="theme_mode"><?php esc_html_e('Theme mode', 'convertybot'); ?></label>
                        <select id="theme_mode" name="theme_mode" class="cb2-field__select">
                            <option value="light" <?php selected(isset($options['theme_mode']) ? $options['theme_mode'] : 'auto', 'light'); ?>><?php esc_html_e('Light', 'convertybot'); ?></option>
                            <option value="dark"  <?php selected(isset($options['theme_mode']) ? $options['theme_mode'] : 'auto', 'dark'); ?>><?php esc_html_e('Dark', 'convertybot'); ?></option>
                            <option value="auto"  <?php selected(isset($options['theme_mode']) ? $options['theme_mode'] : 'auto', 'auto'); ?>><?php esc_html_e('Follow system', 'convertybot'); ?></option>
                        </select>
                        <p class="cb2-field__hint"><?php esc_html_e('Color scheme for the visitor-facing chat widget.', 'convertybot'); ?></p>
                    </div>
                </div>

                <div class="cb2-field">
                    <label class="cb2-field__label" for="header_text"><?php esc_html_e('Welcome header', 'convertybot'); ?></label>
                    <textarea id="header_text" name="header_text" rows="2" class="cb2-field__textarea"><?php echo esc_textarea(stripslashes(isset($options['header_text']) ? $options['header_text'] : __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></textarea>
                </div>

                <div class="cb2-field">
                    <label class="cb2-field__label" for="button_text"><?php esc_html_e('Launcher button label', 'convertybot'); ?></label>
                    <input type="text" id="button_text" name="button_text"
                           value="<?php echo esc_attr(stripslashes(isset($options['button_text']) ? $options['button_text'] : __('Chat with AI Assistant', 'convertybot'))); ?>"
                           class="cb2-field__input">
                </div>

                <div class="cb2-field">
                    <span class="cb2-field__label"><?php esc_html_e('Show widget on', 'convertybot'); ?></span>
                    <div class="cb2-checkbox-group">
                        <?php foreach ($page_options as $value => $label): ?>
                            <label class="cb2-chip">
                                <input type="checkbox" name="show_on_pages[]" value="<?php echo esc_attr($value); ?>" <?php checked(in_array($value, $show_on_pages, true)); ?>>
                                <span><?php echo esc_html($label); ?></span>
                            </label>
                        <?php endforeach; ?>
                    </div>
                </div>

                <!-- ─── Live preview ─── -->
                <div class="cb2-field cb2-preview-wrap">
                    <span class="cb2-field__label"><?php esc_html_e('Live preview', 'convertybot'); ?></span>
                    <div class="cb2-preview chatbot-preview">
                        <div id="chatbot-preview" class="chatbot-widget-preview">
                            <div class="chatbot-header">
                                <span class="header-text"><?php echo esc_html(stripslashes(isset($options['header_text']) ? $options['header_text'] : __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></span>
                            </div>
                            <div class="chatbot-body">
                                <div class="chat-messages">
                                    <div class="message bot-message">
                                        <span class="message-text"><?php echo esc_html(stripslashes(isset($options['header_text']) ? $options['header_text'] : __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></span>
                                    </div>
                                </div>
                            </div>
                            <div class="chatbot-footer">
                                <button type="button" class="chat-button"><?php echo esc_html(stripslashes(isset($options['button_text']) ? $options['button_text'] : __('Chat with AI Assistant', 'convertybot'))); ?></button>
                            </div>
                        </div>
                    </div>
                </div>

                <?php /* v2.3.3 — Custom branding, now functional.
                          Instead of an empty toggle, this block exposes two
                          WP-Media-Library image pickers (avatar + header logo)
                          when the plan allows it. The widget template reads
                          both URLs and renders them in place of the default
                          SVG avatar and header title.

                          Persistence: URLs saved to `options['custom_avatar_url']`
                          and `options['custom_logo_url']` via ajax_save_settings.
                          Plan-gate: respected server-side (sanitize_options +
                          save handler both reject when !$has_custom_branding). */ ?>
                <div class="cb2-field cb2-brand-pickers <?php echo $has_custom_branding ? '' : 'is-locked'; ?>"
                     data-requires="custom_branding">
                    <header class="cb2-subsection__head" style="margin-bottom: 8px;">
                        <h3 class="cb2-subsection__title">
                            <span class="dashicons dashicons-format-image"></span>
                            <?php esc_html_e('Custom branding', 'convertybot'); ?>
                            <?php if (!$has_custom_branding) echo wp_kses_post($render_lock_badge('Growth')); ?>
                        </h3>
                        <p class="cb2-card__desc">
                            <?php esc_html_e('Replace the default bot avatar and (optionally) the widget header title with your own brand. Changes apply instantly on the storefront.', 'convertybot'); ?>
                        </p>
                    </header>

                    <?php
                    $custom_avatar_url = isset($options['custom_avatar_url']) ? $options['custom_avatar_url'] : '';
                    $custom_logo_url   = isset($options['custom_logo_url'])   ? $options['custom_logo_url']   : '';
                    ?>

                    <div class="cb2-brand-grid">
                        <!-- Avatar picker -->
                        <div class="cb2-brand-card">
                            <div class="cb2-brand-card__preview" data-brand-preview="avatar">
                                <?php if ($custom_avatar_url): ?>
                                    <img src="<?php echo esc_url($custom_avatar_url); ?>" alt="" data-brand-img="avatar">
                                <?php else: ?>
                                    <div class="cb2-brand-card__placeholder" data-brand-placeholder="avatar">
                                        <span class="dashicons dashicons-businesswoman"></span>
                                        <span><?php esc_html_e('Default avatar', 'convertybot'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="cb2-brand-card__body">
                                <label class="cb2-field__label"><?php esc_html_e('Bot avatar', 'convertybot'); ?></label>
                                <p class="cb2-field__hint" style="margin: 0 0 10px 0;">
                                    <?php esc_html_e('Square image. Shown in the header and next to each bot message. Recommended 128×128 PNG/JPG.', 'convertybot'); ?>
                                </p>
                                <input type="hidden" id="custom_avatar_url" name="custom_avatar_url"
                                       value="<?php echo esc_attr($custom_avatar_url); ?>">
                                <div class="cb2-brand-card__actions">
                                    <button type="button" class="cb2-btn cb2-btn--primary" data-brand-pick="avatar"
                                            <?php disabled(!$has_custom_branding); ?>>
                                        <span class="dashicons dashicons-upload"></span>
                                        <?php echo $custom_avatar_url ? esc_html__('Change', 'convertybot') : esc_html__('Upload', 'convertybot'); ?>
                                    </button>
                                    <button type="button" class="cb2-btn cb2-btn--ghost" data-brand-clear="avatar"
                                            <?php disabled(!$has_custom_branding || !$custom_avatar_url); ?>>
                                        <?php esc_html_e('Remove', 'convertybot'); ?>
                                    </button>
                                </div>
                            </div>
                        </div>

                        <!-- Logo picker -->
                        <div class="cb2-brand-card">
                            <div class="cb2-brand-card__preview cb2-brand-card__preview--wide" data-brand-preview="logo">
                                <?php if ($custom_logo_url): ?>
                                    <img src="<?php echo esc_url($custom_logo_url); ?>" alt="" data-brand-img="logo">
                                <?php else: ?>
                                    <div class="cb2-brand-card__placeholder" data-brand-placeholder="logo">
                                        <span class="dashicons dashicons-images-alt2"></span>
                                        <span><?php esc_html_e('No logo', 'convertybot'); ?></span>
                                    </div>
                                <?php endif; ?>
                            </div>
                            <div class="cb2-brand-card__body">
                                <label class="cb2-field__label"><?php esc_html_e('Widget header logo', 'convertybot'); ?></label>
                                <p class="cb2-field__hint" style="margin: 0 0 10px 0;">
                                    <?php esc_html_e('Optional. Horizontal logo shown above the chatbot name in the header. Recommended 200×60 PNG with transparent background.', 'convertybot'); ?>
                                </p>
                                <input type="hidden" id="custom_logo_url" name="custom_logo_url"
                                       value="<?php echo esc_attr($custom_logo_url); ?>">
                                <div class="cb2-brand-card__actions">
                                    <button type="button" class="cb2-btn cb2-btn--primary" data-brand-pick="logo"
                                            <?php disabled(!$has_custom_branding); ?>>
                                        <span class="dashicons dashicons-upload"></span>
                                        <?php echo $custom_logo_url ? esc_html__('Change', 'convertybot') : esc_html__('Upload', 'convertybot'); ?>
                                    </button>
                                    <button type="button" class="cb2-btn cb2-btn--ghost" data-brand-clear="logo"
                                            <?php disabled(!$has_custom_branding || !$custom_logo_url); ?>>
                                        <?php esc_html_e('Remove', 'convertybot'); ?>
                                    </button>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <?php /* v2.3.3 — Toggles 2 & 3 are now plan-derived read-only
                          status rows. The "Powered by" badge is auto-hidden by
                          `should_show_convertybot_branding()` based on the live
                          snapshot's `features.convertybot_branding_removal`,
                          and there's no widget-facing implementation for
                          full white label yet — so showing editable toggles
                          that have no effect was misleading UX. */ ?>
                <div class="cb2-plan-status-row <?php echo $has_branding_removal ? 'is-active' : 'is-locked'; ?>">
                    <span class="cb2-plan-status-row__icon dashicons <?php echo $has_branding_removal ? 'dashicons-yes-alt' : 'dashicons-lock'; ?>"></span>
                    <div class="cb2-plan-status-row__body">
                        <div class="cb2-plan-status-row__title">
                            <?php esc_html_e('"Powered by ConvertyBot" badge', 'convertybot'); ?>
                        </div>
                        <div class="cb2-plan-status-row__desc">
                            <?php if ($has_branding_removal): ?>
                                <?php
                                /* translators: %s: current plan name */
                                printf(
                                    esc_html__('Automatically hidden — included with your %s plan.', 'convertybot'),
                                    '<strong>' . esc_html(ucfirst(str_replace('_', ' ', $current_plan))) . '</strong>'
                                );
                                ?>
                            <?php else: ?>
                                <?php esc_html_e('Shown in the widget footer. Upgrade to Pro to hide it.', 'convertybot'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!$has_branding_removal): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>"
                           class="cb2-btn cb2-btn--ghost cb2-btn--sm"><?php esc_html_e('Upgrade', 'convertybot'); ?></a>
                    <?php endif; ?>
                </div>

                <div class="cb2-plan-status-row <?php echo $has_white_label ? 'is-active' : 'is-locked'; ?>">
                    <span class="cb2-plan-status-row__icon dashicons <?php echo $has_white_label ? 'dashicons-yes-alt' : 'dashicons-lock'; ?>"></span>
                    <div class="cb2-plan-status-row__body">
                        <div class="cb2-plan-status-row__title">
                            <?php esc_html_e('Full white-label', 'convertybot'); ?>
                        </div>
                        <div class="cb2-plan-status-row__desc">
                            <?php if ($has_white_label): ?>
                                <?php
                                /* translators: %s: current plan name */
                                printf(
                                    esc_html__('Every reference to ConvertyBot is stripped from your widget — included with your %s plan.', 'convertybot'),
                                    '<strong>' . esc_html(ucfirst(str_replace('_', ' ', $current_plan))) . '</strong>'
                                );
                                ?>
                            <?php else: ?>
                                <?php esc_html_e('Strip every reference to ConvertyBot (for resellers and agencies). Upgrade to Business.', 'convertybot'); ?>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php if (!$has_white_label): ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-subscription')); ?>"
                           class="cb2-btn cb2-btn--ghost cb2-btn--sm"><?php esc_html_e('Upgrade', 'convertybot'); ?></a>
                    <?php endif; ?>
                </div>
            </div>
        </section>

        <!-- ===================== VOICE & PERSONA ===================== -->
        <section id="cb-panel-voice"
                 role="tabpanel"
                 aria-labelledby="cb-tab-voice"
                 class="cb2-card cb2-panel"
                 data-panel="voice"
                 hidden>
            <header class="cb2-card__head">
                <div>
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-microphone"></span>
                        <?php esc_html_e('Voice & persona', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Give your assistant a name, voice and conversation style.', 'convertybot'); ?>
                    </p>
                </div>
            </header>

            <div class="cb2-card__body">
                <div class="cb2-grid cb2-grid--two">
                    <div class="cb2-field">
                        <label class="cb2-field__label" for="chatbot_name"><?php esc_html_e('Chatbot name', 'convertybot'); ?></label>
                        <input type="text" id="chatbot_name" name="chatbot_name"
                               value="<?php echo esc_attr(stripslashes(isset($options['chatbot_name']) ? $options['chatbot_name'] : 'Gabriel')); ?>"
                               class="cb2-field__input">
                        <p class="cb2-field__hint"><?php esc_html_e('Popular choices: Gabriel, Sophia, Alex, Emma, Marcus, Luna.', 'convertybot'); ?></p>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="chatbot_gender"><?php esc_html_e('Avatar style', 'convertybot'); ?></label>
                        <select id="chatbot_gender" name="chatbot_gender" class="cb2-field__select">
                            <option value="male"    <?php selected(isset($options['chatbot_gender']) ? $options['chatbot_gender'] : 'male', 'male'); ?>><?php esc_html_e('Male avatar', 'convertybot'); ?></option>
                            <option value="female"  <?php selected(isset($options['chatbot_gender']) ? $options['chatbot_gender'] : 'male', 'female'); ?>><?php esc_html_e('Female avatar', 'convertybot'); ?></option>
                            <option value="neutral" <?php selected(isset($options['chatbot_gender']) ? $options['chatbot_gender'] : 'male', 'neutral'); ?>><?php esc_html_e('Neutral avatar', 'convertybot'); ?></option>
                        </select>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="chatbot_persona"><?php esc_html_e('Personality', 'convertybot'); ?></label>
                        <select id="chatbot_persona" name="chatbot_persona" class="cb2-field__select">
                            <option value="friendly"     <?php selected(isset($options['chatbot_persona']) ? $options['chatbot_persona'] : 'friendly', 'friendly'); ?>><?php esc_html_e('Friendly & approachable', 'convertybot'); ?></option>
                            <option value="professional" <?php selected(isset($options['chatbot_persona']) ? $options['chatbot_persona'] : 'friendly', 'professional'); ?>><?php esc_html_e('Professional & formal', 'convertybot'); ?></option>
                            <option value="casual"       <?php selected(isset($options['chatbot_persona']) ? $options['chatbot_persona'] : 'friendly', 'casual'); ?>><?php esc_html_e('Casual & relaxed', 'convertybot'); ?></option>
                            <option value="expert"       <?php selected(isset($options['chatbot_persona']) ? $options['chatbot_persona'] : 'friendly', 'expert'); ?>><?php esc_html_e('Expert & knowledgeable', 'convertybot'); ?></option>
                        </select>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="typing_speed"><?php esc_html_e('Response style', 'convertybot'); ?></label>
                        <select id="typing_speed" name="typing_speed" class="cb2-field__select">
                            <option value="slow"   <?php selected(isset($options['typing_speed']) ? $options['typing_speed'] : 'normal', 'slow'); ?>><?php esc_html_e('Slow & deliberate', 'convertybot'); ?></option>
                            <option value="normal" <?php selected(isset($options['typing_speed']) ? $options['typing_speed'] : 'normal', 'normal'); ?>><?php esc_html_e('Natural pace', 'convertybot'); ?></option>
                            <option value="fast"   <?php selected(isset($options['typing_speed']) ? $options['typing_speed'] : 'normal', 'fast'); ?>><?php esc_html_e('Quick & efficient', 'convertybot'); ?></option>
                        </select>
                        <p class="cb2-field__hint"><?php esc_html_e('How quickly the bot types out responses.', 'convertybot'); ?></p>
                    </div>
                </div>

                <div class="cb2-field">
                    <label class="cb2-field__label" for="welcome_message"><?php esc_html_e('Greeting message', 'convertybot'); ?></label>
                    <textarea id="welcome_message" name="welcome_message" rows="3" class="cb2-field__textarea"><?php echo esc_textarea(stripslashes(isset($options['welcome_message']) ? $options['welcome_message'] : $default_welcome)); ?></textarea>
                    <p class="cb2-field__hint"><?php esc_html_e('First message customers see. Use {name} to insert the chatbot name.', 'convertybot'); ?></p>
                </div>

                <div class="cb2-field">
                    <label class="cb2-field__label" for="farewell_message"><?php esc_html_e('Farewell message', 'convertybot'); ?></label>
                    <textarea id="farewell_message" name="farewell_message" rows="2" class="cb2-field__textarea"><?php echo esc_textarea(stripslashes(isset($options['farewell_message']) ? $options['farewell_message'] : __('Thanks for stopping by — happy shopping!', 'convertybot'))); ?></textarea>
                </div>

                <div class="cb2-field">
                    <label class="cb2-toggle">
                        <input type="checkbox" id="emoji_reactions" name="emoji_reactions" value="1"
                               <?php checked(isset($options['emoji_reactions']) ? $options['emoji_reactions'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Enable emojis in messages', 'convertybot'); ?></span>
                    </label>
                    <p class="cb2-field__hint"><?php esc_html_e('Lets the bot sprinkle relevant emojis to feel more human.', 'convertybot'); ?></p>
                </div>
            </div>
        </section>

        <!-- ===================== PROACTIVE STRATEGIES ===================== -->
        <section id="cb-panel-strategies"
                 role="tabpanel"
                 aria-labelledby="cb-tab-strategies"
                 class="cb2-card cb2-panel"
                 data-panel="strategies"
                 hidden>
            <header class="cb2-card__head">
                <div>
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-chart-line"></span>
                        <?php esc_html_e('Proactive engagement strategies', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Enable one or more playbooks for how your chatbot engages visitors. Strategies not included in your current plan appear locked — upgrade to unlock them.', 'convertybot'); ?>
                    </p>
                </div>
            </header>

            <div class="cb2-card__body">
                <div class="convertybot-strategy-selector">
                    <!--
                        TODO(Epic 8): Persist `enabled_strategies` via POST /api/merchant/strategies (future endpoint).
                        For now this UI writes to the existing WP options array; backend still reads legacy
                        `engagement_level` integer. Once /api/merchant/strategies ships, replace the hidden
                        engagement_level field with an AJAX call from admin-configuration.js.
                    -->
                    <input type="hidden" id="engagement_level" name="engagement_level"
                           value="<?php echo esc_attr(isset($options['engagement_level']) ? $options['engagement_level'] : 4); ?>">

                    <div class="cb-strategy-grid">
                        <?php foreach ($strategies as $slug => $strategy):
                            // v2.3.3 — render checked state from the saved
                            // option regardless of what the stale PHP
                            // `$current_plan` thinks is "allowed". The source
                            // of truth is `$enabled_strategies` on the Shop.
                            // `applyAllowedStrategies()` in admin-configuration.js
                            // then runs after /merchant/plan returns and
                            // updates the locked/disabled overlay to match
                            // the live plan. Previously, gating `$is_enabled`
                            // on `$is_allowed` meant a saved strategy like
                            // 'host' was rendered UNCHECKED whenever the
                            // stale tier said only ghost was allowed — so
                            // after every save + refresh nothing looked
                            // selected until the user picked again.
                            $is_allowed = in_array($slug, $allowed_strategies, true);
                            $is_enabled = in_array($slug, $enabled_strategies, true);
                            $card_classes = 'cb-strategy-card';
                            if (!$is_allowed) $card_classes .= ' cb-strategy-card--locked';
                            if ($is_enabled)  $card_classes .= ' is-active';
                        ?>
                            <label class="<?php echo esc_attr($card_classes); ?>"
                                   data-strategy="<?php echo esc_attr($slug); ?>"
                                   style="--cb-strat-color: <?php echo esc_attr($strategy['color']); ?>;">

                                <?php /* v2.3.3 — render without `disabled` at the PHP layer.
                                          admin-configuration.js::applyAllowedStrategies()
                                          re-applies the live plan's disabled state after
                                          /merchant/plan returns. Gating here with the
                                          stale `$is_allowed` meant disabled checkboxes
                                          never submitted — so even a legitimately saved
                                          strategy got silently dropped on the next Save. */ ?>
                                <input type="checkbox"
                                       name="enabled_strategies[]"
                                       value="<?php echo esc_attr($slug); ?>"
                                       class="cb-strategy-toggle"
                                       data-strategy="<?php echo esc_attr($slug); ?>"
                                       <?php checked($is_enabled); ?>>

                                <?php if (!$is_allowed): ?>
                                    <span class="cb-strategy-card__lock">
                                        <span class="dashicons dashicons-lock"></span>
                                        <?php esc_html_e('Upgrade to unlock', 'convertybot'); ?>
                                    </span>
                                <?php endif; ?>

                                <div class="cb-strategy-card__head">
                                    <span class="cb-strategy-card__icon" aria-hidden="true"><?php echo esc_html($strategy['emoji']); ?></span>
                                    <div>
                                        <div class="cb-strategy-card__name"><?php echo esc_html($strategy['name']); ?></div>
                                        <div class="cb-strategy-card__tag"><?php echo esc_html($strategy['tagline']); ?></div>
                                    </div>
                                </div>

                                <p class="cb-strategy-card__desc"><?php echo esc_html($strategy['description']); ?></p>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <p class="cb2-field__hint" style="margin-top:14px;">
                        <?php
                        /* translators: %s: plan name */
                        printf(
                            wp_kses_post(__('Current plan: <strong>%s</strong>. Locked strategies reflect plan gating — upgrade from the Subscription page.', 'convertybot')),
                            esc_html(ucfirst(str_replace('_', ' ', $current_plan)))
                        );
                        ?>
                    </p>
                </div>
            </div>
        </section>

        <!-- ===================== CONVERSATION BEHAVIOR ===================== -->
        <section id="cb-panel-behavior"
                 role="tabpanel"
                 aria-labelledby="cb-tab-behavior"
                 class="cb2-card cb2-panel"
                 data-panel="behavior"
                 hidden>
            <header class="cb2-card__head">
                <div>
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-format-chat"></span>
                        <?php esc_html_e('Conversation behavior', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Sessions, history, sounds and small UX details.', 'convertybot'); ?>
                    </p>
                </div>
            </header>

            <div class="cb2-card__body">
                <div class="cb2-grid cb2-grid--three">
                    <div class="cb2-field">
                        <label class="cb2-field__label" for="session_timeout"><?php esc_html_e('Session timeout', 'convertybot'); ?></label>
                        <div class="cb2-input-suffix">
                            <input type="number" id="session_timeout" name="session_timeout"
                                   value="<?php echo esc_attr(isset($options['session_timeout']) ? $options['session_timeout'] : 30); ?>"
                                   min="5" max="120" class="cb2-field__input">
                            <span><?php esc_html_e('min', 'convertybot'); ?></span>
                        </div>
                        <p class="cb2-field__hint"><?php esc_html_e('Inactive chats close after this delay.', 'convertybot'); ?></p>
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="max_suggestions"><?php esc_html_e('Max product suggestions', 'convertybot'); ?></label>
                        <input type="number" id="max_suggestions" name="max_suggestions"
                               value="<?php echo esc_attr(isset($options['max_suggestions']) ? $options['max_suggestions'] : 5); ?>"
                               min="1" max="10" class="cb2-field__input">
                    </div>

                    <div class="cb2-field">
                        <label class="cb2-field__label" for="response_delay"><?php esc_html_e('Typing delay', 'convertybot'); ?></label>
                        <div class="cb2-input-suffix">
                            <input type="number" id="response_delay" name="response_delay"
                                   value="<?php echo esc_attr(isset($options['response_delay']) ? $options['response_delay'] : 1500); ?>"
                                   min="0" max="10000" class="cb2-field__input">
                            <span><?php esc_html_e('ms', 'convertybot'); ?></span>
                        </div>
                        <p class="cb2-field__hint"><?php esc_html_e('Simulates a human reply pause.', 'convertybot'); ?></p>
                    </div>
                </div>

                <div class="cb2-toggles">
                    <label class="cb2-toggle">
                        <input type="checkbox" id="chatbot_enabled" name="chatbot_enabled" value="1"
                               <?php checked(isset($options['chatbot_enabled']) ? $options['chatbot_enabled'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Chatbot is live on the storefront', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="auto_open" name="auto_open" value="1"
                               <?php checked(isset($options['auto_open']) ? $options['auto_open'] : false); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Auto-open chat on page load', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="conversation_persistence" name="conversation_persistence" value="1"
                               <?php checked(isset($options['conversation_persistence']) ? $options['conversation_persistence'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Remember conversations for returning visitors', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="show_typing_indicator" name="show_typing_indicator" value="1"
                               <?php checked(isset($options['show_typing_indicator']) ? $options['show_typing_indicator'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Show typing indicator', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="show_timestamps" name="show_timestamps" value="1"
                               <?php checked(isset($options['show_timestamps']) ? $options['show_timestamps'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Show message timestamps', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="show_online_status" name="show_online_status" value="1"
                               <?php checked(isset($options['show_online_status']) ? $options['show_online_status'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Show online status indicator', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="response_suggestions" name="response_suggestions" value="1"
                               <?php checked(isset($options['response_suggestions']) ? $options['response_suggestions'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Quick reply suggestions', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="sound_enabled" name="sound_enabled" value="1"
                               <?php checked(isset($options['sound_enabled']) ? $options['sound_enabled'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Play notification sounds', 'convertybot'); ?></span>
                    </label>
                </div>

                <div class="cb2-field cb2-field--slider">
                    <label class="cb2-field__label" for="sound_volume"><?php esc_html_e('Sound volume', 'convertybot'); ?></label>
                    <div class="cb2-slider-row">
                        <input type="range" id="sound_volume" name="sound_volume" min="0" max="1" step="0.1"
                               value="<?php echo esc_attr(isset($options['sound_volume']) ? $options['sound_volume'] : 0.5); ?>"
                               class="cb2-field__range"
                               oninput="this.nextElementSibling.value = Math.round(this.value * 100) + '%'">
                        <output><?php echo esc_html(number_format_i18n(round((isset($options['sound_volume']) ? $options['sound_volume'] : 0.5) * 100))); ?>%</output>
                    </div>
                </div>
            </div>
        </section>

        <!-- ===================== ADVANCED ===================== -->
        <section id="cb-panel-advanced"
                 role="tabpanel"
                 aria-labelledby="cb-tab-advanced"
                 class="cb2-card cb2-panel"
                 data-panel="advanced"
                 hidden>
            <header class="cb2-card__head">
                <div>
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-admin-tools"></span>
                        <?php esc_html_e('Advanced', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Engagement fallback, consent banner, debug mode and integration access.', 'convertybot'); ?>
                    </p>
                </div>
            </header>

            <div class="cb2-card__body">
                <?php
                /**
                 * v2.1.2 — the legacy engagement-level dropdown was removed.
                 *
                 * Why: the Proactive Strategies tab is the source of truth and
                 * enforces plan-aware selection (locks strategies your plan
                 * doesn't unlock). A second, independent editor here let admins
                 * pick a level their plan didn't permit, silently overriding the
                 * strategies tab. Confusing + plan-bypass risk.
                 *
                 * What we do instead:
                 *   - The integer field stays as a HIDDEN input so old backends
                 *     that still read `engagement_level` keep working.
                 *   - The value is auto-computed from the enabled strategies on
                 *     save (see admin-configuration.js — mirrors the highest
                 *     enabled strategy to this integer).
                 *   - A tiny read-only display confirms the current value so the
                 *     merchant understands nothing is missing.
                 */
                $level = isset($options['engagement_level']) ? (int) $options['engagement_level'] : 4;
                $names = array(1 => 'Ghost', 2 => 'Host', 3 => 'Guide', 4 => 'Advisor', 5 => 'Hunter', 6 => 'Closer', 7 => 'Blitz');
                $display = isset($names[$level]) ? $names[$level] : '—';
                ?>
                <input type="hidden" id="engagement_level_fallback" name="engagement_level_fallback" value="<?php echo (int) $level; ?>">
                <div class="cb2-field cb2-field--readonly">
                    <label class="cb2-field__label"><?php esc_html_e('Current engagement level', 'convertybot'); ?></label>
                    <div class="cb2-field__readonly-value" id="engagement_level_display">
                        <strong><?php echo (int) $level; ?></strong> — <?php echo esc_html($display); ?>
                        <span class="cb2-field__readonly-badge"><?php esc_html_e('auto-synced', 'convertybot'); ?></span>
                    </div>
                    <p class="cb2-field__hint"><?php printf(
                        /* translators: %s is the link label */
                        esc_html__('Derived from your enabled strategies (%s). To change it, toggle strategies in the Proactive strategies tab — your plan decides which ones are available.', 'convertybot'),
                        '<a href="#tab-strategies" data-switch-tab="strategies"><strong>' . esc_html__('Proactive strategies', 'convertybot') . '</strong></a>'
                    ); ?></p>
                </div>

                <div class="cb2-toggles">
                    <?php /* v2.3.3 — marker so the save handler knows this form slice
                              actually rendered the engagement_tracking checkbox. Without
                              it, any save from a tab that didn't include the checkbox
                              would silently flip it to false. See class-admin.php. */ ?>
                    <input type="hidden" name="engagement_tracking_present" value="1">
                    <label class="cb2-toggle">
                        <input type="checkbox" id="engagement_tracking" name="engagement_tracking" value="1"
                               <?php checked(isset($options['engagement_tracking']) ? $options['engagement_tracking'] : true); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Track visitor engagement for analytics', 'convertybot'); ?></span>
                    </label>

                    <label class="cb2-toggle">
                        <input type="checkbox" id="show_cookie_consent" name="show_cookie_consent" value="1"
                               <?php checked(isset($options['show_cookie_consent']) ? $options['show_cookie_consent'] : false); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Show ConvertyBot consent banner', 'convertybot'); ?></span>
                    </label>
                </div>

                <p class="cb2-field__hint">
                    <strong><?php esc_html_e('Banner OFF:', 'convertybot'); ?></strong>
                    <?php esc_html_e('Tracking starts immediately (implied consent — only if your store already has a CMP).', 'convertybot'); ?><br>
                    <strong><?php esc_html_e('Banner ON:', 'convertybot'); ?></strong>
                    <?php esc_html_e('Tracking waits until the visitor clicks "Accept".', 'convertybot'); ?>
                </p>

                <div class="cb2-field">
                    <label class="cb2-field__label" for="consent_banner_text"><?php esc_html_e('Consent banner text', 'convertybot'); ?></label>
                    <textarea id="consent_banner_text" name="consent_banner_text" rows="2" class="cb2-field__textarea"><?php echo esc_textarea(stripslashes(isset($options['consent_banner_text']) ? $options['consent_banner_text'] : __('We use cookies to improve your shopping experience and analyse chat interactions.', 'convertybot'))); ?></textarea>
                </div>

                <div class="cb2-toggles">
                    <label class="cb2-toggle">
                        <input type="checkbox" id="debug_mode" name="debug_mode" value="1"
                               <?php checked(isset($options['debug_mode']) ? $options['debug_mode'] : false); ?>>
                        <span class="cb2-toggle__track"></span>
                        <span class="cb2-toggle__label"><?php esc_html_e('Debug mode (verbose console logs)', 'convertybot'); ?></span>
                    </label>
                </div>

                <?php /* v2.3.3 — Public API access moved to the Developer tab.
                          All API-related UX now lives in one place. */ ?>
            </div>
        </section>

        <?php
        // ============================================================
        // DEVELOPER PANEL — v2.3.3
        // ============================================================
        // Self-contained reference for merchants who want to integrate
        // ConvertyBot into their own apps. Read-only — no settings to
        // save here, no impact on the form's POST. Onboarding tour
        // ignores this tab (only spotlights the first 5).
        $api_url_for_dev = isset($options['api_url']) && !empty($options['api_url'])
            ? rtrim($options['api_url'], '/')
            : 'https://api.convertybot.com/api';
        // Mask the secret key — show prefix + suffix only.
        $plugin_key = isset($options['api_key']) ? (string) $options['api_key'] : '';
        $plugin_key_display = $plugin_key
            ? (substr($plugin_key, 0, 12) . str_repeat('•', 8) . substr($plugin_key, -4))
            : '';
        // v2.3.4 — also resolve the merchant's cbt_pk_ token so the
        // quick-start examples render the REAL token, not a placeholder.
        // Falls back to a clear placeholder if the merchant hasn't
        // generated one yet (Business+ plan required).
        $public_token = isset($options['public_api_token']) ? (string) $options['public_api_token'] : '';
        $public_token_for_curl = $public_token !== '' ? $public_token : 'cbt_pk_GENERATE_ONE_BELOW';
        ?>
        <section id="cb-panel-developer"
                 role="tabpanel"
                 aria-labelledby="cb-tab-developer"
                 class="cb2-panel"
                 data-panel="developer"
                 hidden>

            <div class="cb2-card cb2-dev-card">
                <header class="cb2-card__head">
                    <h2 class="cb2-card__title">
                        <span class="dashicons dashicons-editor-code"></span>
                        <?php esc_html_e('Build with the ConvertyBot API', 'convertybot'); ?>
                    </h2>
                    <p class="cb2-card__desc">
                        <?php esc_html_e('Two API keys with strict, non-overlapping roles. The plugin uses the secret sk_live_ key to talk to ConvertyBot internally. For any external app you build (CRM, custom dashboard, Zapier, partner integration), generate the cbt_pk_ public token and use only the /api/public/* endpoints. The two are NOT interchangeable.', 'convertybot'); ?>
                    </p>
                </header>

                <div class="cb2-card__body">

                    <!-- ─── Two keys at a glance ─── -->
                    <div class="cb2-dev-keymap">
                        <div class="cb2-dev-keymap__row">
                            <span class="cb2-dev-keymap__col cb2-dev-keymap__col--head"><?php esc_html_e('When', 'convertybot'); ?></span>
                            <span class="cb2-dev-keymap__col cb2-dev-keymap__col--head"><?php esc_html_e('Use this key', 'convertybot'); ?></span>
                        </div>
                        <div class="cb2-dev-keymap__row">
                            <span class="cb2-dev-keymap__col"><?php esc_html_e('The WordPress plugin talking to ConvertyBot', 'convertybot'); ?></span>
                            <span class="cb2-dev-keymap__col"><code>sk_live_…</code> — <?php esc_html_e('Plugin connection key', 'convertybot'); ?></span>
                        </div>
                        <div class="cb2-dev-keymap__row">
                            <span class="cb2-dev-keymap__col"><?php esc_html_e('Your own external app reading analytics or pushing events', 'convertybot'); ?></span>
                            <span class="cb2-dev-keymap__col"><code>cbt_pk_…</code> — <?php esc_html_e('Public API token', 'convertybot'); ?></span>
                        </div>
                    </div>

                    <!-- ─── Plugin connection key ─── -->
                    <div class="cb2-dev-section">
                        <h3 class="cb2-dev-section__title">
                            <span class="dashicons dashicons-admin-network"></span>
                            <?php esc_html_e('Plugin connection key', 'convertybot'); ?>
                            <span class="cb2-dev-pill cb2-dev-pill--secret"><?php esc_html_e('Secret', 'convertybot'); ?></span>
                        </h3>
                        <p class="cb2-dev-section__desc">
                            <?php esc_html_e('Used by the WordPress plugin to authenticate its own requests to the ConvertyBot backend. Already configured for you — you should NOT need to copy or share this key. Sending it from outside the plugin (Postman, partner apps, browser code) is BLOCKED by the backend on /api/public/* and not recommended elsewhere. For external integrations, generate the Public API token below.', 'convertybot'); ?>
                        </p>
                        <div class="cb2-dev-key-row">
                            <code class="cb2-dev-key" data-dev-key="plugin"><?php echo esc_html($plugin_key_display ?: __('(not set)', 'convertybot')); ?></code>
                            <?php if ($plugin_key): ?>
                            <button type="button" class="cb2-btn cb2-btn--secondary" data-dev-toggle="plugin">
                                <span class="dashicons dashicons-visibility"></span>
                                <?php esc_html_e('Show', 'convertybot'); ?>
                            </button>
                            <button type="button" class="cb2-btn cb2-btn--primary" data-dev-copy data-dev-copy-source="plugin"
                                    data-full-key="<?php echo esc_attr($plugin_key); ?>">
                                <span class="dashicons dashicons-clipboard"></span>
                                <?php esc_html_e('Copy', 'convertybot'); ?>
                            </button>
                            <?php endif; ?>
                        </div>
                    </div>

                    <!-- ─── Public API token (Business+) ─── -->
                    <div class="cb2-dev-section cb2-field--gated <?php echo $has_api_access ? '' : 'is-locked'; ?>"
                         data-requires="api_access">
                        <h3 class="cb2-dev-section__title">
                            <span class="dashicons dashicons-share-alt2"></span>
                            <?php esc_html_e('Public API token', 'convertybot'); ?>
                            <span class="cb2-dev-pill cb2-dev-pill--public"><?php esc_html_e('External', 'convertybot'); ?></span>
                            <?php if (!$has_api_access) echo wp_kses_post($render_lock_badge('Business')); ?>
                        </h3>
                        <p class="cb2-dev-section__desc">
                            <?php esc_html_e('Use this for ANY external integration: CRM, BI dashboard, Zapier zap, partner app, Postman test. Required on every /api/public/* call. The token can: read your plan + usage, send/receive AI chat messages, list orders / customers / coupons, ingest custom events. CORS-restrictable per origin. Rate-limited (100 req/min, 10000 req/day) per token. Every call is recorded in the API call history below. Available on Business and above.', 'convertybot'); ?>
                        </p>

                        <div class="cb2-dev-field">
                            <label class="cb2-dev-field__label" for="public_api_token"><?php esc_html_e('Token', 'convertybot'); ?></label>
                            <div class="cb2-dev-key-row">
                                <input type="text" id="public_api_token" name="public_api_token"
                                       value="<?php echo esc_attr(isset($options['public_api_token']) ? $options['public_api_token'] : ''); ?>"
                                       class="cb2-dev-input cb2-dev-input--mono"
                                       placeholder="cbt_pk_…"
                                       <?php disabled(!$has_api_access); ?>>
                                <button type="button" class="cb2-btn cb2-btn--secondary" id="cb-regen-token" <?php disabled(!$has_api_access); ?>>
                                    <span class="dashicons dashicons-update"></span>
                                    <?php esc_html_e('Regenerate', 'convertybot'); ?>
                                </button>
                            </div>
                            <p class="cb2-dev-section__hint"><?php esc_html_e('Send as the X-API-Key header on requests to /api/public/*. Treat this as a secret.', 'convertybot'); ?></p>
                        </div>

                        <div class="cb2-dev-field">
                            <label class="cb2-dev-field__label" for="api_allowed_origins"><?php esc_html_e('Allowed CORS origins', 'convertybot'); ?></label>
                            <input type="text" id="api_allowed_origins" name="api_allowed_origins"
                                   value="<?php echo esc_attr(isset($options['api_allowed_origins']) ? $options['api_allowed_origins'] : ''); ?>"
                                   class="cb2-dev-input"
                                   placeholder="https://app.example.com, https://admin.example.com"
                                   <?php disabled(!$has_api_access); ?>>
                            <p class="cb2-dev-section__hint"><?php esc_html_e('Comma-separated list. Leave empty to allow only same-origin requests.', 'convertybot'); ?></p>
                        </div>
                    </div>

                    <!-- ─── Quick start ─── -->
                    <div class="cb2-dev-section">
                        <h3 class="cb2-dev-section__title">
                            <span class="dashicons dashicons-controls-play"></span>
                            <?php esc_html_e('Quick start', 'convertybot'); ?>
                        </h3>
                        <p class="cb2-dev-section__desc">
                            <?php
                            // v2.3.4 — strict separation made explicit. The two
                            // key types are NOT interchangeable any more.
                            esc_html_e('Two distinct keys, two distinct surfaces:', 'convertybot');
                            ?>
                        </p>
                        <ul class="cb2-dev-keylist">
                            <li>
                                <code>sk_live_…</code> —
                                <strong><?php esc_html_e('Plugin/widget internal use.', 'convertybot'); ?></strong>
                                <?php esc_html_e('Never share. Reserved for /merchant, /chat, /tracking, /admin.', 'convertybot'); ?>
                            </li>
                            <li>
                                <code>cbt_pk_…</code> —
                                <strong><?php esc_html_e('External apps & integrations.', 'convertybot'); ?></strong>
                                <?php esc_html_e('Use it for Postman, Zapier, partner apps, custom dashboards. Required for every /api/public/* call. Tracked in the API call history below.', 'convertybot'); ?>
                            </li>
                        </ul>

                        <p class="cb2-dev-section__desc" style="margin-top: 16px;">
                            <?php esc_html_e('Plan + usage — internal (sk_live_, plugin only):', 'convertybot'); ?>
                        </p>
                        <pre class="cb2-dev-code"><code>curl -H "X-API-Key: <?php echo esc_html($plugin_key ?: 'sk_live_…'); ?>" \
     <?php echo esc_html($api_url_for_dev); ?>/merchant/plan</code></pre>

                        <p class="cb2-dev-section__desc" style="margin-top: 16px;">
                            <?php esc_html_e('Same data from an external app (cbt_pk_):', 'convertybot'); ?>
                        </p>
                        <pre class="cb2-dev-code"><code>curl -H "X-API-Key: <?php echo esc_html($public_token_for_curl); ?>" \
     <?php echo esc_html($api_url_for_dev); ?>/public/plan</code></pre>

                        <p class="cb2-dev-section__desc" style="margin-top: 16px;">
                            <?php esc_html_e('Send a chat message from an external app (cbt_pk_):', 'convertybot'); ?>
                        </p>
                        <pre class="cb2-dev-code"><code>curl -X POST -H "X-API-Key: <?php echo esc_html($public_token_for_curl); ?>" \
     -H "Content-Type: application/json" \
     -d '{"message":"Hello, do you have blue t-shirts?"}' \
     <?php echo esc_html($api_url_for_dev); ?>/public/chat/messages</code></pre>

                        <p class="cb2-dev-section__desc" style="margin-top: 16px;">
                            <?php esc_html_e('List the last 10 orders (cbt_pk_):', 'convertybot'); ?>
                        </p>
                        <pre class="cb2-dev-code"><code>curl -H "X-API-Key: <?php echo esc_html($public_token_for_curl); ?>" \
     <?php echo esc_html($api_url_for_dev); ?>/public/orders?limit=10</code></pre>
                        <?php if ($public_token === ''): ?>
                            <p class="cb2-dev-section__hint" style="margin-top: 8px; color: #b45309;">
                                <span class="dashicons dashicons-warning"></span>
                                <?php esc_html_e("You haven't generated a Public API token yet. The cbt_pk_ examples above show a placeholder — generate a real token in the section below to make these calls work.", 'convertybot'); ?>
                            </p>
                        <?php endif; ?>
                    </div>

                    <!-- ─── Endpoint reference ─── -->
                    <div class="cb2-dev-section">
                        <h3 class="cb2-dev-section__title">
                            <span class="dashicons dashicons-list-view"></span>
                            <?php esc_html_e('Endpoint reference', 'convertybot'); ?>
                        </h3>
                        <p class="cb2-dev-section__desc">
                            <?php esc_html_e('Hover any row to see an example request body and response.', 'convertybot'); ?>
                        </p>
                        <?php
                        // v2.3.3 — every endpoint listed below ships an
                        // example request + response. Stored as PHP arrays so
                        // we get clean syntax-highlighted JSON in the popover
                        // (json_encode + JSON_PRETTY_PRINT). Keep this list
                        // aligned with the actual mounted routes — if a path
                        // changes server-side, mirror the change here.
                        $cb_endpoints = array(
                            // ── sk_live_ (plugin internal only — NOT for external apps) ──
                            array(
                                'method' => 'GET',
                                'path'   => '/merchant/plan',
                                'desc'   => __('Current plan, status, quota, features and billing dates.', 'convertybot'),
                                'auth'   => 'sk_live_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'plan' => array(
                                        'plan' => 'business',
                                        'planDisplayName' => 'Business',
                                        'status' => 'active',
                                        'isActive' => true,
                                        'billing' => array(
                                            'interval' => 'yearly',
                                            'nextBillingDate' => '2027-02-12T00:00:00.000Z',
                                            'currentPeriodStart' => '2026-02-12T00:00:00.000Z',
                                            'currentPeriodEnd' => '2027-02-12T00:00:00.000Z',
                                        ),
                                        'quota' => array(
                                            'conversationsLimit' => 10000,
                                            'conversationsUsed' => 42,
                                            'extraConversations' => 0,
                                            'visitorsLimit' => 100000,
                                            'visitorsUsed' => 318,
                                        ),
                                        'features' => array(
                                            'smart_coupons' => true,
                                            'analytics' => true,
                                            'export' => true,
                                            'custom_branding' => true,
                                            'api_access' => true,
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/merchant/usage',
                                'desc'   => __('Live counters only (conversations + visitors). Lighter than /plan.', 'convertybot'),
                                'auth'   => 'sk_live_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'usage' => array(
                                        'conversationsLimit' => 10000,
                                        'conversationsUsed' => 42,
                                        'extraConversations' => 0,
                                        'visitorsLimit' => 100000,
                                        'visitorsUsed' => 318,
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'POST',
                                'path'   => '/chat',
                                'desc'   => __('Send a message, get an AI reply with optional product cards + coupon offers. INTERNAL — for the plugin/widget. External callers should use /api/public/chat/messages with a cbt_pk_ token instead.', 'convertybot'),
                                'auth'   => 'sk_live_',
                                'request' => array(
                                    'session_id' => 'sess_demo',
                                    'message' => 'Hello, do you have any blue t-shirts?',
                                    'context' => array('storeUrl' => 'https://yourshop.com'),
                                ),
                                'response' => array(
                                    'success' => true,
                                    'data' => array(
                                        'session_id' => 'sess_demo',
                                        'ai_response' => array(
                                            'message' => 'Yes! Here are our top blue t-shirts in stock right now.',
                                            'metadata' => array(
                                                'products' => array(
                                                    array('id' => 'prod_001', 'name' => 'Classic Blue Tee', 'price' => 19.99),
                                                ),
                                            ),
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'POST',
                                'path'   => '/merchant/strategies',
                                'desc'   => __('Update the proactive-engagement strategy for your shop.', 'convertybot'),
                                'auth'   => 'sk_live_',
                                'request' => array(
                                    'strategies' => array('host'),
                                ),
                                'response' => array(
                                    'ok' => true,
                                    'strategies' => array('ghost', 'host'),
                                    'rejectedUpgradeRequired' => array(),
                                ),
                            ),
                            // ── cbt_pk_ (external apps) ──
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/ping',
                                'desc'   => __('Health check — confirms your token is valid.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'shop' => 'shop_xxxxxxxxxxxxxx',
                                    'plan' => 'business',
                                    'timestamp' => '2026-04-19T23:46:18.591Z',
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/plan',
                                'desc'   => __('Full plan state — tier, status, billing, quota, features. Mirrors /merchant/plan for external use.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'plan' => array(
                                        'plan' => 'business',
                                        'planDisplayName' => 'Business',
                                        'status' => 'active',
                                        'isActive' => true,
                                        'billing' => array(
                                            'interval' => 'yearly',
                                            'nextBillingDate' => '2027-02-12T00:00:00.000Z',
                                            'currentPeriodStart' => '2026-02-12T00:00:00.000Z',
                                            'currentPeriodEnd' => '2027-02-12T00:00:00.000Z',
                                        ),
                                        'quota' => array(
                                            'conversationsLimit' => 10000,
                                            'conversationsUsed' => 42,
                                            'extraConversations' => 0,
                                            'visitorsLimit' => 100000,
                                            'visitorsUsed' => 318,
                                        ),
                                        'features' => array(
                                            'smart_coupons' => true, 'analytics' => true,
                                            'export' => true, 'custom_branding' => true,
                                            'api_access' => true,
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/usage',
                                'desc'   => __('Live counters only (conversations + visitors). Lighter than /plan — perfect for a dashboard widget that polls every minute.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'usage' => array(
                                        'conversationsLimit' => 10000,
                                        'conversationsUsed' => 42,
                                        'extraConversations' => 0,
                                        'visitorsLimit' => 100000,
                                        'visitorsUsed' => 318,
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/me',
                                'desc'   => __('Compact shop profile — name, plan, status, isActive flag.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'shopId' => 'shop_xxxxxxxxxxxxxx',
                                    'shopName' => 'Your Shop',
                                    'plan' => 'business',
                                    'status' => 'active',
                                    'isActive' => true,
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/analytics/summary',
                                'desc'   => __('Aggregated KPIs for the current billing period — perfect for an external BI dashboard.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'period' => array(
                                        'start' => '2026-02-12T00:00:00.000Z',
                                        'end' => '2027-02-12T00:00:00.000Z',
                                    ),
                                    'conversations' => array(
                                        'used' => 42, 'limit' => 10000, 'extraFromPacks' => 0,
                                    ),
                                    'visitors' => array(
                                        'used' => 318, 'limit' => 100000,
                                    ),
                                    'stats' => array(
                                        'couponsGeneratedThisMonth' => 3,
                                        'totalConversationsLifetime' => 1284,
                                        'totalRevenueLifetime' => 12480.50,
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'POST',
                                'path'   => '/api/public/events',
                                'desc'   => __('Push a custom business event from your external app (CRM, POS, automation).', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => array(
                                    'eventName' => 'pos.checkout_completed',
                                    'payload' => array(
                                        'orderId' => 'pos_4421',
                                        'amount' => 89.50,
                                        'currency' => 'EUR',
                                    ),
                                ),
                                'response' => array(
                                    'ok' => true,
                                    'accepted' => true,
                                ),
                            ),
                            // ── v2.3.4 — new public endpoints ──
                            array(
                                'method' => 'POST',
                                'path'   => '/api/public/chat/messages',
                                'desc'   => __('Send a message and get the AI reply. Session is created automatically if sessionId is omitted. Replaces /chat for external callers.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => array(
                                    'message' => 'Hello, do you have blue t-shirts?',
                                    'sessionId' => 'sess_abc (optional — new session if omitted)',
                                    'userInfo' => array('userEmail' => 'shopper@example.com'),
                                ),
                                'response' => array(
                                    'ok' => true,
                                    'sessionId' => 'sess_abcdef',
                                    'message' => array(
                                        'id' => 'msg_xyz',
                                        'content' => 'Yes! Here are our top blue t-shirts in stock.',
                                        'products' => array(
                                            array('id' => 'prod_001', 'name' => 'Classic Blue Tee', 'price' => 19.99),
                                        ),
                                        'coupons' => array(),
                                        'actions' => array(),
                                        'timestamp' => '2026-04-26T10:00:00.000Z',
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/orders',
                                'desc'   => __('List recent orders (read-only). Supports limit, offset, since (ISO date).', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'total' => 142,
                                    'limit' => 25,
                                    'offset' => 0,
                                    'items' => array(
                                        array(
                                            'id' => 'order_xxx',
                                            'orderNumber' => '#1042',
                                            'platform' => 'woocommerce',
                                            'total' => 89.50,
                                            'currency' => 'EUR',
                                            'status' => 'completed',
                                            'customerEmail' => 'shopper@example.com',
                                            'usedCoupon' => 'WELCOME10',
                                            'createdAt' => '2026-04-25T14:00:00.000Z',
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/orders/:id',
                                'desc'   => __('Full order detail by id. 404 if the order is not in your shop.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'order' => array(
                                        'id' => 'order_xxx',
                                        'orderNumber' => '#1042',
                                        'lineItems' => array(),
                                        'total' => 89.50,
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/customers',
                                'desc'   => __('List customers (read-only). Supports limit, offset, since.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'total' => 318,
                                    'limit' => 25,
                                    'offset' => 0,
                                    'items' => array(
                                        array(
                                            'id' => 'cust_xxx',
                                            'email' => 'shopper@example.com',
                                            'firstName' => 'Alex',
                                            'lastName' => 'Smith',
                                            'ordersCount' => 3,
                                            'totalSpent' => 240.50,
                                            'createdAt' => '2026-01-12T00:00:00.000Z',
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/customers/:id',
                                'desc'   => __('Full customer detail by id.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'customer' => array(
                                        'id' => 'cust_xxx',
                                        'email' => 'shopper@example.com',
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/coupons',
                                'desc'   => __('List recent coupons issued by your shop (read-only).', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'total' => 17,
                                    'limit' => 25,
                                    'offset' => 0,
                                    'items' => array(
                                        array(
                                            'id' => 'coup_xxx',
                                            'code' => 'WELCOME10',
                                            'discountType' => 'percentage',
                                            'amount' => 10,
                                            'status' => 'active',
                                            'usageLimit' => 1,
                                            'usedCount' => 0,
                                            'expiresAt' => '2026-05-26T00:00:00.000Z',
                                            'createdAt' => '2026-04-26T00:00:00.000Z',
                                        ),
                                    ),
                                ),
                            ),
                            array(
                                'method' => 'GET',
                                'path'   => '/api/public/coupons/:id',
                                'desc'   => __('Full coupon detail by id.', 'convertybot'),
                                'auth'   => 'cbt_pk_',
                                'request' => null,
                                'response' => array(
                                    'ok' => true,
                                    'coupon' => array(
                                        'id' => 'coup_xxx',
                                        'code' => 'WELCOME10',
                                    ),
                                ),
                            ),
                        );
                        ?>
                        <table class="cb2-dev-table widefat striped">
                            <thead>
                                <tr>
                                    <th style="width:80px"><?php esc_html_e('Method', 'convertybot'); ?></th>
                                    <th><?php esc_html_e('Endpoint', 'convertybot'); ?></th>
                                    <th><?php esc_html_e('What it does', 'convertybot'); ?></th>
                                    <th style="width:90px"><?php esc_html_e('Auth', 'convertybot'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($cb_endpoints as $i => $ep):
                                $method_class = strtolower($ep['method']);
                                $req_json = $ep['request'] === null ? '' : wp_json_encode($ep['request'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                                $res_json = wp_json_encode($ep['response'], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);
                            ?>
                                <tr class="cb2-dev-endpoint-row" data-endpoint-row="<?php echo esc_attr($i); ?>">
                                    <td><span class="cb2-dev-method cb2-dev-method--<?php echo esc_attr($method_class); ?>"><?php echo esc_html($ep['method']); ?></span></td>
                                    <td><code><?php echo esc_html($ep['path']); ?></code></td>
                                    <td><?php echo esc_html($ep['desc']); ?></td>
                                    <td><code><?php echo esc_html($ep['auth']); ?></code></td>
                                </tr>
                                <tr class="cb2-dev-endpoint-detail" data-endpoint-detail="<?php echo esc_attr($i); ?>" hidden>
                                    <td colspan="4">
                                        <div class="cb2-dev-detail-grid">
                                            <?php if ($req_json): ?>
                                            <div class="cb2-dev-detail-pane">
                                                <div class="cb2-dev-detail-pane__head">
                                                    <span class="dashicons dashicons-arrow-up-alt"></span>
                                                    <?php esc_html_e('Request body', 'convertybot'); ?>
                                                </div>
                                                <pre class="cb2-dev-detail-code"><code><?php echo esc_html($req_json); ?></code></pre>
                                            </div>
                                            <?php else: ?>
                                            <div class="cb2-dev-detail-pane cb2-dev-detail-pane--empty">
                                                <div class="cb2-dev-detail-pane__head">
                                                    <span class="dashicons dashicons-arrow-up-alt"></span>
                                                    <?php esc_html_e('Request body', 'convertybot'); ?>
                                                </div>
                                                <p class="cb2-dev-detail-empty"><?php esc_html_e('(No body — query parameters or headers only)', 'convertybot'); ?></p>
                                            </div>
                                            <?php endif; ?>
                                            <div class="cb2-dev-detail-pane">
                                                <div class="cb2-dev-detail-pane__head">
                                                    <span class="dashicons dashicons-arrow-down-alt"></span>
                                                    <?php esc_html_e('Response body', 'convertybot'); ?>
                                                </div>
                                                <pre class="cb2-dev-detail-code"><code><?php echo esc_html($res_json); ?></code></pre>
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                        <p class="cb2-dev-section__hint">
                            <?php
                            /* translators: %s: API base URL */
                            printf(
                                esc_html__('Base URL: %s', 'convertybot'),
                                '<code>' . esc_html($api_url_for_dev) . '</code>'
                            );
                            ?>
                            &nbsp;·&nbsp;
                            <?php esc_html_e('Click any row to expand request/response.', 'convertybot'); ?>
                        </p>
                    </div>

                    <!-- ─── API call history (v2.3.3) ─── -->
                    <div class="cb2-dev-section">
                        <h3 class="cb2-dev-section__title">
                            <span class="dashicons dashicons-chart-line"></span>
                            <?php esc_html_e('API call history', 'convertybot'); ?>
                        </h3>
                        <p class="cb2-dev-section__desc">
                            <?php esc_html_e('Every call to your /api/public/* endpoints from external apps, with status, duration, origin, and the body that was sent. Last 30 days retained.', 'convertybot'); ?>
                        </p>

                        <!-- Stats strip -->
                        <div class="cb2-apilog-stats" id="cb-apilog-stats">
                            <div class="cb2-apilog-stat">
                                <div class="cb2-apilog-stat__value" data-stat="total">—</div>
                                <div class="cb2-apilog-stat__label"><?php esc_html_e('Calls (24h)', 'convertybot'); ?></div>
                            </div>
                            <div class="cb2-apilog-stat">
                                <div class="cb2-apilog-stat__value" data-stat="successRate">—</div>
                                <div class="cb2-apilog-stat__label"><?php esc_html_e('Success rate', 'convertybot'); ?></div>
                            </div>
                            <div class="cb2-apilog-stat">
                                <div class="cb2-apilog-stat__value" data-stat="avgDuration">—</div>
                                <div class="cb2-apilog-stat__label"><?php esc_html_e('Avg. duration', 'convertybot'); ?></div>
                            </div>
                            <div class="cb2-apilog-stat">
                                <div class="cb2-apilog-stat__value" data-stat="topPath" title="">—</div>
                                <div class="cb2-apilog-stat__label"><?php esc_html_e('Top endpoint', 'convertybot'); ?></div>
                            </div>
                            <div class="cb2-apilog-stat">
                                <div class="cb2-apilog-stat__value" data-stat="topOrigin" title="">—</div>
                                <div class="cb2-apilog-stat__label"><?php esc_html_e('Top origin', 'convertybot'); ?></div>
                            </div>
                        </div>

                        <!-- Controls -->
                        <div class="cb2-apilog-controls">
                            <div class="cb2-apilog-controls__filters">
                                <label>
                                    <?php esc_html_e('Status', 'convertybot'); ?>
                                    <select id="cb-apilog-status">
                                        <option value="all"><?php esc_html_e('All', 'convertybot'); ?></option>
                                        <option value="success"><?php esc_html_e('Success', 'convertybot'); ?></option>
                                        <option value="error"><?php esc_html_e('Errors only', 'convertybot'); ?></option>
                                    </select>
                                </label>
                                <label>
                                    <?php esc_html_e('Path contains', 'convertybot'); ?>
                                    <input type="text" id="cb-apilog-path" placeholder="/analytics" />
                                </label>
                            </div>
                            <div class="cb2-apilog-controls__actions">
                                <label class="cb2-apilog-autorefresh">
                                    <input type="checkbox" id="cb-apilog-autorefresh">
                                    <?php esc_html_e('Auto-refresh', 'convertybot'); ?>
                                </label>
                                <button type="button" class="cb2-btn cb2-btn--secondary" id="cb-apilog-refresh">
                                    <span class="dashicons dashicons-update"></span>
                                    <?php esc_html_e('Refresh', 'convertybot'); ?>
                                </button>
                                <button type="button" class="cb2-btn cb2-btn--ghost" id="cb-apilog-export">
                                    <span class="dashicons dashicons-download"></span>
                                    <?php esc_html_e('Export CSV', 'convertybot'); ?>
                                </button>
                            </div>
                        </div>

                        <!-- Table with inline pagination (v2.3.4) -->
                        <div class="cb2-apilog-tablewrap">
                            <table class="cb2-apilog-table widefat striped" id="cb-apilog-table">
                                <thead>
                                    <tr>
                                        <th style="width:140px"><?php esc_html_e('When', 'convertybot'); ?></th>
                                        <th style="width:70px"><?php esc_html_e('Method', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Path', 'convertybot'); ?></th>
                                        <th style="width:70px"><?php esc_html_e('Status', 'convertybot'); ?></th>
                                        <th style="width:80px"><?php esc_html_e('Duration', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Origin', 'convertybot'); ?></th>
                                        <th style="width:110px"><?php esc_html_e('Token', 'convertybot'); ?></th>
                                    </tr>
                                </thead>
                                <tbody id="cb-apilog-body">
                                    <tr><td colspan="7" class="cb2-apilog-empty">
                                        <em><?php esc_html_e('Loading…', 'convertybot'); ?></em>
                                    </td></tr>
                                </tbody>
                            </table>
                        </div>
                        <div class="cb2-apilog-pagination" id="cb-apilog-pagination" hidden>
                            <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" id="cb-apilog-prev">
                                <span class="dashicons dashicons-arrow-left-alt2"></span>
                                <?php esc_html_e('Previous', 'convertybot'); ?>
                            </button>
                            <span class="cb2-apilog-pageinfo" id="cb-apilog-pageinfo">—</span>
                            <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" id="cb-apilog-next">
                                <?php esc_html_e('Next', 'convertybot'); ?>
                                <span class="dashicons dashicons-arrow-right-alt2"></span>
                            </button>
                        </div>
                    </div>

                    <!-- ─── Help link ─── -->
                    <div class="cb2-dev-help">
                        <span class="dashicons dashicons-editor-help"></span>
                        <?php esc_html_e('Need a deeper dive? Reach support — happy to help with custom integrations.', 'convertybot'); ?>
                        <a href="mailto:support@convertybot.com">support@convertybot.com</a>
                    </div>
                </div>
            </div>
        </section>

        <!-- ============================================================ -->
        <!-- STICKY SAVE BAR + INLINE RESULT                               -->
        <!-- ============================================================ -->
        <div id="config-result" class="cb2-result" role="status" aria-live="polite"></div>

        <div class="cb2-savebar" id="cb-savebar" aria-hidden="true">
            <div class="cb2-savebar__inner">
                <span class="cb2-savebar__hint">
                    <span class="dashicons dashicons-edit"></span>
                    <?php esc_html_e('You have unsaved changes', 'convertybot'); ?>
                </span>
                <div class="cb2-savebar__actions">
                    <button type="button" class="cb2-btn cb2-btn--ghost" id="cb-savebar-discard">
                        <?php esc_html_e('Discard', 'convertybot'); ?>
                    </button>
                    <input type="submit" name="submit" class="cb2-btn cb2-btn--primary" value="<?php esc_attr_e('Save changes', 'convertybot'); ?>">
                </div>
            </div>
        </div>

        <p class="cb2-bottom-submit">
            <input type="submit" name="submit" class="cb2-btn cb2-btn--primary" value="<?php esc_attr_e('Save configuration', 'convertybot'); ?>">
        </p>
    </form>
</div>

<style>
/* v2.3.3 — Developer tab styling. Self-contained so we don't touch the
   shared admin-configuration.css. */
.cb2-dev-card .cb2-card__body { padding: 0; }
.cb2-dev-keymap {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    overflow: hidden;
    margin: 0 0 28px 0;
}
.cb2-dev-keymap__row {
    display: contents;
}
.cb2-dev-keymap__col {
    padding: 12px 16px;
    font-size: 13.5px;
    color: #374151;
    background: #fff;
    border-bottom: 1px solid #f3f4f6;
}
.cb2-dev-keymap__col--head {
    font-weight: 700;
    background: #fafbff;
    color: #111827;
    font-size: 11.5px;
    letter-spacing: 0.06em;
    text-transform: uppercase;
}
.cb2-dev-keymap__row:last-child .cb2-dev-keymap__col { border-bottom: 0; }
.cb2-dev-keymap code {
    background: #eef2ff;
    color: #3730a3;
    padding: 2px 8px;
    border-radius: 4px;
    font-size: 12px;
    font-family: SFMono-Regular, Consolas, monospace;
    margin-right: 6px;
}
.cb2-dev-keymap a {
    color: #3b5bff;
    font-weight: 600;
    text-decoration: none;
    font-size: 12.5px;
}
.cb2-dev-keymap a:hover { text-decoration: underline; }

.cb2-dev-section {
    margin-bottom: 28px;
    padding-bottom: 24px;
    border-bottom: 1px solid #f3f4f6;
}
.cb2-dev-section:last-of-type { border-bottom: 0; padding-bottom: 0; }
.cb2-dev-section__title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 15px;
    font-weight: 700;
    color: #111827;
    margin: 0 0 8px 0;
}
.cb2-dev-section__title .dashicons { color: #3b5bff; }
.cb2-dev-section__desc {
    font-size: 13.5px;
    color: #4b5563;
    line-height: 1.55;
    margin: 0 0 12px 0;
}
.cb2-dev-section__hint {
    font-size: 12.5px;
    color: #6b7280;
    margin: 10px 0 0 0;
}

.cb2-dev-pill {
    display: inline-flex;
    align-items: center;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    padding: 2px 8px;
    border-radius: 9999px;
    border: 1px solid transparent;
    margin-left: 6px;
}
.cb2-dev-pill--secret {
    background: #fef3c7;
    color: #92400e;
    border-color: #fde68a;
}
.cb2-dev-pill--public {
    background: #dcfce7;
    color: #166534;
    border-color: #86efac;
}

.cb2-dev-field {
    margin-top: 14px;
}
.cb2-dev-field__label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 6px;
    letter-spacing: 0.02em;
}
.cb2-dev-input {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 10px 12px;
    font-size: 13px;
    background: #fff;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
}
.cb2-dev-input:focus {
    outline: none;
    border-color: #3b5bff;
    box-shadow: 0 0 0 3px rgba(59, 91, 255, 0.12);
}
.cb2-dev-input:disabled {
    background: #f3f4f6;
    color: #9ca3af;
    cursor: not-allowed;
}
.cb2-dev-input--mono { font-family: SFMono-Regular, Consolas, monospace; }

.cb2-dev-section.is-locked { opacity: 0.7; }
.cb2-dev-section.is-locked .cb2-dev-input,
.cb2-dev-section.is-locked .cb2-btn {
    cursor: not-allowed;
}

/* ── v2.3.3 — Custom-branding pickers ── */
.cb2-brand-pickers.is-locked { opacity: 0.55; pointer-events: none; }
.cb2-brand-grid {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(280px, 1fr));
    gap: 16px;
    margin-top: 10px;
}
.cb2-brand-card {
    display: flex;
    flex-direction: column;
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    overflow: hidden;
    transition: border-color 0.15s ease;
}
.cb2-brand-card:hover { border-color: #c7d2fe; }
.cb2-brand-card__preview {
    display: flex;
    align-items: center;
    justify-content: center;
    height: 140px;
    background:
        linear-gradient(135deg, #eef2ff 0%, #f5f3ff 100%);
    padding: 14px;
}
.cb2-brand-card__preview--wide { background: #fff; border-bottom: 1px solid #f3f4f6; }
.cb2-brand-card__preview img {
    max-width: 100%;
    max-height: 100%;
    border-radius: 10px;
    object-fit: contain;
    box-shadow: 0 4px 14px rgba(15, 23, 42, 0.08);
}
.cb2-brand-card__placeholder {
    display: flex;
    flex-direction: column;
    align-items: center;
    gap: 4px;
    color: #9ca3af;
    font-size: 12px;
}
.cb2-brand-card__placeholder .dashicons { font-size: 32px; width: 32px; height: 32px; }
.cb2-brand-card__body {
    padding: 14px 16px;
    display: flex;
    flex-direction: column;
    gap: 4px;
    flex: 1;
}
.cb2-brand-card__actions {
    display: flex;
    gap: 6px;
    margin-top: auto;
    padding-top: 6px;
}
.cb2-brand-card__actions .cb2-btn { font-size: 12.5px; padding: 6px 10px; }
.cb2-brand-card__actions .cb2-btn .dashicons {
    font-size: 14px; width: 14px; height: 14px; line-height: 14px; margin-right: 2px;
}

/* ── v2.3.3 — plan-status info rows (replaces dummy toggles 2 & 3) ── */
.cb2-plan-status-row {
    display: flex;
    align-items: center;
    gap: 14px;
    padding: 14px 16px;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    margin-top: 12px;
    background: #fafbff;
}
.cb2-plan-status-row.is-active {
    background: #f0fdf4;
    border-color: #bbf7d0;
}
.cb2-plan-status-row.is-locked {
    background: #fffbeb;
    border-color: #fde68a;
}
.cb2-plan-status-row__icon {
    font-size: 22px;
    width: 22px;
    height: 22px;
    flex: 0 0 22px;
}
.cb2-plan-status-row.is-active .cb2-plan-status-row__icon { color: #059669; }
.cb2-plan-status-row.is-locked .cb2-plan-status-row__icon { color: #d97706; }
.cb2-plan-status-row__body { flex: 1; }
.cb2-plan-status-row__title {
    font-size: 14px;
    font-weight: 700;
    color: #111827;
    margin-bottom: 2px;
}
.cb2-plan-status-row__desc {
    font-size: 12.5px;
    color: #4b5563;
    line-height: 1.5;
}
.cb2-plan-status-row__desc strong { color: #111827; }
.cb2-btn--sm { padding: 5px 10px !important; font-size: 12px !important; }

/* ── v2.3.3 — Endpoint reference expandable rows ── */
.cb2-dev-method {
    display: inline-block;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.06em;
    padding: 3px 8px;
    border-radius: 6px;
    text-align: center;
    min-width: 48px;
}
.cb2-dev-method--get  { background: #dbeafe; color: #1e3a8a; }
.cb2-dev-method--post { background: #dcfce7; color: #14532d; }
.cb2-dev-method--put  { background: #fef3c7; color: #78350f; }
.cb2-dev-method--delete { background: #fee2e2; color: #7f1d1d; }
.cb2-dev-endpoint-row { cursor: pointer; transition: background-color 0.15s ease; }
.cb2-dev-endpoint-row:hover { background: #fafbff !important; }
.cb2-dev-endpoint-row.is-expanded { background: #eef2ff !important; }
.cb2-dev-endpoint-row.is-expanded code { background: #c7d2fe; color: #1e3a8a; }
.cb2-dev-endpoint-detail td { padding: 0 !important; background: #f9fafb; }
.cb2-dev-detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
    border-top: 2px solid #c7d2fe;
}
@media (max-width: 900px) {
    .cb2-dev-detail-grid { grid-template-columns: 1fr; }
}
.cb2-dev-detail-pane {
    padding: 14px 16px;
    border-right: 1px solid #e5e7eb;
}
.cb2-dev-detail-pane:last-child { border-right: 0; }
.cb2-dev-detail-pane__head {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #6b7280;
    margin-bottom: 8px;
}
.cb2-dev-detail-pane__head .dashicons {
    font-size: 14px; width: 14px; height: 14px; line-height: 14px;
    color: #3b5bff;
}
.cb2-dev-detail-code {
    background: #0f172a;
    color: #e2e8f0;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 11.5px;
    line-height: 1.5;
    overflow-x: auto;
    margin: 0;
    max-height: 320px;
    font-family: SFMono-Regular, Consolas, "Liberation Mono", monospace;
}
/* v2.3.3 — WP admin defaults `code { color: #d63638; background: rgba(...); }`
   which won out over our `pre` color and made the JSON nearly invisible
   (faint ghost on dark background — see screenshot from user). Force the
   inner <code> back to `inherit` so the dark-block readable color wins. */
.cb2-dev-detail-code code {
    color: #e2e8f0 !important;
    background: transparent !important;
    padding: 0 !important;
    font-size: 11.5px !important;
    font-family: SFMono-Regular, Consolas, "Liberation Mono", monospace !important;
    border: 0 !important;
    box-shadow: none !important;
    white-space: pre;
}
/* Same fix for the Quick-start curl examples higher up the page. */
.cb2-dev-code code {
    color: #e2e8f0 !important;
    background: transparent !important;
    padding: 0 !important;
    border: 0 !important;
    box-shadow: none !important;
}
.cb2-dev-detail-empty {
    margin: 0;
    color: #9ca3af;
    font-style: italic;
    font-size: 12px;
    padding: 8px 0;
}

/* ── v2.3.3 — API call history ── */
.cb2-apilog-stats {
    display: grid;
    grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
    gap: 10px;
    margin: 14px 0 16px 0;
}
.cb2-apilog-stat {
    background: #fafbff;
    border: 1px solid #e5e7eb;
    border-radius: 10px;
    padding: 12px 14px;
    text-align: center;
}
.cb2-apilog-stat__value {
    font-size: 18px;
    font-weight: 700;
    color: #111827;
    line-height: 1.2;
    word-break: break-word;
}
.cb2-apilog-stat__label {
    font-size: 11px;
    font-weight: 600;
    letter-spacing: 0.05em;
    text-transform: uppercase;
    color: #6b7280;
    margin-top: 4px;
}

.cb2-apilog-controls {
    display: flex;
    flex-wrap: wrap;
    gap: 10px;
    align-items: flex-end;
    justify-content: space-between;
    margin-bottom: 10px;
}
.cb2-apilog-controls__filters { display: flex; gap: 12px; flex-wrap: wrap; }
.cb2-apilog-controls__filters label {
    display: inline-flex;
    flex-direction: column;
    font-size: 11px;
    font-weight: 600;
    color: #374151;
    gap: 4px;
}
.cb2-apilog-controls__filters select,
.cb2-apilog-controls__filters input[type="text"] {
    padding: 6px 10px;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    font-size: 13px;
    min-width: 140px;
}
.cb2-apilog-controls__actions { display: flex; gap: 8px; align-items: center; }
.cb2-apilog-autorefresh {
    font-size: 12px;
    color: #374151;
    display: inline-flex;
    align-items: center;
    gap: 5px;
}

/* v2.3.4 — key separation explainer list. */
.cb2-dev-keylist {
    list-style: none;
    margin: 8px 0 4px;
    padding: 0;
    display: grid;
    gap: 8px;
}
.cb2-dev-keylist li {
    background: #f9fafb;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 10px 12px;
    font-size: 13px;
    line-height: 1.55;
    color: #374151;
}
.cb2-dev-keylist code {
    background: #eef2ff;
    color: #3730a3;
    padding: 1px 6px;
    border-radius: 4px;
    font-weight: 600;
}
.cb2-apilog-tablewrap { overflow-x: auto; border-radius: 8px; }
/* v2.3.4 — pagination footer under the inline table. */
.cb2-apilog-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding: 12px 0 4px;
    margin-top: 6px;
    border-top: 1px solid #f3f4f6;
}
.cb2-apilog-pageinfo {
    font-size: 12.5px;
    color: #4b5563;
}
.cb2-apilog-pagination [disabled] {
    opacity: 0.45;
    cursor: not-allowed;
}
.cb2-apilog-table {
    font-size: 12.5px;
    width: 100%;
}
.cb2-apilog-table th {
    font-size: 11px;
    letter-spacing: 0.04em;
    text-transform: uppercase;
    color: #6b7280;
}
.cb2-apilog-table td { vertical-align: top; padding: 10px 12px; }
.cb2-apilog-table code {
    background: #f3f4f6;
    color: #1f2937;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 11.5px;
}
.cb2-apilog-row { cursor: pointer; transition: background-color 0.15s ease; }
.cb2-apilog-row:hover { background: #fafbff !important; }
.cb2-apilog-row.is-expanded { background: #eef2ff !important; }

.cb2-apilog-status {
    display: inline-block;
    font-weight: 700;
    font-size: 11px;
    padding: 2px 8px;
    border-radius: 6px;
    letter-spacing: 0.02em;
}
.cb2-apilog-status--2xx { background: #dcfce7; color: #166534; }
.cb2-apilog-status--3xx { background: #dbeafe; color: #1e3a8a; }
.cb2-apilog-status--4xx { background: #fef3c7; color: #92400e; }
.cb2-apilog-status--5xx { background: #fee2e2; color: #7f1d1d; }

.cb2-apilog-method {
    display: inline-block;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.06em;
    padding: 2px 7px;
    border-radius: 5px;
}
.cb2-apilog-method--get    { background: #dbeafe; color: #1e3a8a; }
.cb2-apilog-method--post   { background: #dcfce7; color: #14532d; }
.cb2-apilog-method--put    { background: #fef3c7; color: #78350f; }
.cb2-apilog-method--delete { background: #fee2e2; color: #7f1d1d; }
.cb2-apilog-method--options { background: #f3f4f6; color: #374151; }

.cb2-apilog-detail-row td {
    background: #0f172a !important;
    padding: 0 !important;
}
.cb2-apilog-detail-grid {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0;
}
@media (max-width: 900px) { .cb2-apilog-detail-grid { grid-template-columns: 1fr; } }
.cb2-apilog-detail-pane {
    padding: 14px 16px;
    border-right: 1px solid rgba(255,255,255,0.08);
}
.cb2-apilog-detail-pane:last-child { border-right: 0; }
.cb2-apilog-detail-pane__head {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.08em;
    text-transform: uppercase;
    color: #9ca3af;
    margin-bottom: 8px;
}
.cb2-apilog-detail-pane__code {
    background: #030712;
    color: #e2e8f0 !important;
    padding: 12px 14px;
    border-radius: 8px;
    font-size: 11.5px !important;
    line-height: 1.5;
    overflow-x: auto;
    white-space: pre;
    font-family: SFMono-Regular, Consolas, monospace !important;
    max-height: 260px;
    margin: 0;
}
.cb2-apilog-detail-meta {
    display: grid;
    grid-template-columns: auto 1fr;
    gap: 4px 12px;
    font-size: 11.5px;
    color: #cbd5e1;
}
.cb2-apilog-detail-meta b { color: #e2e8f0; font-weight: 600; }
.cb2-apilog-empty {
    text-align: center;
    padding: 20px !important;
    color: #9ca3af;
}

.cb2-dev-key-row {
    display: flex;
    align-items: stretch;
    gap: 8px;
    flex-wrap: wrap;
}
.cb2-dev-key {
    flex: 1 1 320px;
    display: inline-flex;
    align-items: center;
    padding: 10px 14px;
    background: #0f172a;
    color: #e2e8f0;
    font-family: SFMono-Regular, Consolas, monospace;
    font-size: 13px;
    border-radius: 8px;
    letter-spacing: 0.02em;
    user-select: all;
}

.cb2-dev-code {
    background: #0f172a;
    color: #e2e8f0;
    border-radius: 8px;
    padding: 14px 16px;
    font-family: SFMono-Regular, Consolas, monospace;
    font-size: 12.5px;
    line-height: 1.55;
    overflow-x: auto;
    margin: 0;
}
.cb2-dev-code code {
    background: transparent;
    color: inherit;
    padding: 0;
    font-size: inherit;
}

.cb2-dev-table {
    margin-top: 6px;
    font-size: 13px;
}
.cb2-dev-table th, .cb2-dev-table td {
    padding: 10px 12px;
    vertical-align: top;
}
.cb2-dev-table code {
    background: #f3f4f6;
    padding: 2px 6px;
    border-radius: 4px;
    font-size: 12px;
}

.cb2-dev-help {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    margin-top: 20px;
    padding: 12px 16px;
    background: #eef2ff;
    border-left: 3px solid #3b5bff;
    border-radius: 6px;
    font-size: 13px;
    color: #1f2937;
}
.cb2-dev-help .dashicons { color: #3b5bff; }
.cb2-dev-help a { color: #3b5bff; font-weight: 600; text-decoration: none; margin-left: 4px; }
.cb2-dev-help a:hover { text-decoration: underline; }
</style>

<script>
/* v2.3.3 — Developer tab: show/hide secret key + copy + regenerate token. */
(function () {
    'use strict';

    // Regenerate the public API token. The token is generated client-side
    // (cryptographically strong hex) and dropped straight into the input,
    // which marks the form dirty — the merchant then clicks Save to persist
    // it via the regular config-save AJAX path. This avoids a dedicated
    // backend round-trip and keeps the UX immediate.
    function generatePublicToken() {
        var bytes = new Uint8Array(24);
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        var hex = Array.prototype.map.call(bytes, function (b) {
            return ('0' + b.toString(16)).slice(-2);
        }).join('');
        return 'cbt_pk_' + hex;
    }

    // ─── v2.3.3 — API call history ─────────────────────────────────────
    // Full observability for /api/public/* traffic: stats + filterable
    // table + expandable rows + CSV export + 10 s auto-refresh.
    (function () {
        var $table   = document.getElementById('cb-apilog-body');
        var $stats   = document.getElementById('cb-apilog-stats');
        var $refresh = document.getElementById('cb-apilog-refresh');
        var $export  = document.getElementById('cb-apilog-export');
        var $autoRef = document.getElementById('cb-apilog-autorefresh');
        var $status  = document.getElementById('cb-apilog-status');
        var $path    = document.getElementById('cb-apilog-path');
        if (!$table) return;

        var lastRows = [];
        var autoRefInterval = null;

        function methodClass(m) {
            return 'cb2-apilog-method cb2-apilog-method--' + (m || 'get').toLowerCase();
        }
        function statusClass(s) {
            var bucket = Math.floor((s || 0) / 100) + 'xx';
            return 'cb2-apilog-status cb2-apilog-status--' + bucket;
        }
        function relTime(iso) {
            var t = new Date(iso).getTime();
            if (!t) return '—';
            var diff = Math.max(0, (Date.now() - t) / 1000);
            if (diff < 60)    return Math.round(diff) + 's ago';
            if (diff < 3600)  return Math.round(diff / 60) + 'm ago';
            if (diff < 86400) return Math.round(diff / 3600) + 'h ago';
            return new Date(iso).toLocaleDateString();
        }
        function fmtDuration(ms) {
            if (ms == null) return '—';
            if (ms < 1000) return ms + ' ms';
            return (ms / 1000).toFixed(2) + ' s';
        }
        function escapeHtml(s) {
            return String(s == null ? '' : s)
                .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
        }

        function renderStats(stats) {
            function set(name, value, title) {
                var el = $stats.querySelector('[data-stat="' + name + '"]');
                if (!el) return;
                el.textContent = value == null || value === '' ? '—' : value;
                if (title != null) el.setAttribute('title', title);
            }
            if (!stats || !stats.total) {
                set('total', '0');
                set('successRate', '—');
                set('avgDuration', '—');
                set('topPath', '—', '');
                set('topOrigin', '—', '');
                return;
            }
            set('total', stats.total.toLocaleString());
            set('successRate', (stats.successRate != null ? stats.successRate + '%' : '—'));
            set('avgDuration', fmtDuration(stats.avgDurationMs));
            set('topPath',
                stats.topPath ? stats.topPath.path : '—',
                stats.topPath ? stats.topPath.path + ' · ' + stats.topPath.count + ' calls' : '');
            set('topOrigin',
                stats.topOrigin ? stats.topOrigin.origin : (stats.total > 0 ? '(same-origin)' : '—'),
                stats.topOrigin ? stats.topOrigin.origin + ' · ' + stats.topOrigin.count + ' calls' : '');
        }

        // v2.3.4 — inline pagination (10 rows / page).
        var PAGE_SIZE = 10;
        var currentPage = 0;
        var $pagination = document.getElementById('cb-apilog-pagination');
        var $pageInfo   = document.getElementById('cb-apilog-pageinfo');
        var $prevBtn    = document.getElementById('cb-apilog-prev');
        var $nextBtn    = document.getElementById('cb-apilog-next');

        function rowHtml(r, i) {
            return '<tr class="cb2-apilog-row" data-apilog-row="' + i + '">' +
                '<td title="' + escapeHtml(r.createdAt || r.timestamp || '') + '">' + escapeHtml(relTime(r.createdAt || r.timestamp)) + '</td>' +
                '<td><span class="' + methodClass(r.method) + '">' + escapeHtml(r.method || 'GET') + '</span></td>' +
                '<td><code>' + escapeHtml(r.path || '/') + '</code></td>' +
                '<td><span class="' + statusClass(r.statusCode) + '">' + escapeHtml(r.statusCode || '') + '</span></td>' +
                '<td>' + escapeHtml(fmtDuration(r.durationMs)) + '</td>' +
                '<td>' + (r.origin ? '<code>' + escapeHtml(r.origin) + '</code>' : '<span style="color:#9ca3af">same-origin</span>') + '</td>' +
                '<td>' + (r.tokenFingerprint ? '<code>' + escapeHtml(r.tokenFingerprint) + '</code>' : '—') + '</td>' +
            '</tr>' +
            '<tr class="cb2-apilog-detail-row" data-apilog-detail="' + i + '" hidden><td colspan="7">' +
                '<div class="cb2-apilog-detail-grid">' +
                    '<div class="cb2-apilog-detail-pane">' +
                        '<div class="cb2-apilog-detail-pane__head">' +
                            '<span class="dashicons dashicons-info"></span> Request metadata' +
                        '</div>' +
                        '<div class="cb2-apilog-detail-meta">' +
                            '<b>IP</b><span>' + escapeHtml(r.ip || '—') + '</span>' +
                            '<b>User-Agent</b><span>' + escapeHtml(r.userAgent || '—') + '</span>' +
                            '<b>Origin</b><span>' + escapeHtml(r.origin || '(same-origin)') + '</span>' +
                            '<b>Request size</b><span>' + escapeHtml(r.requestBytes != null ? r.requestBytes + ' B' : '—') + '</span>' +
                            '<b>Response size</b><span>' + escapeHtml(r.responseBytes != null ? r.responseBytes + ' B' : '—') + '</span>' +
                            (r.errorMessage ? '<b>Error</b><span style="color:#fca5a5">' + escapeHtml(r.errorMessage) + '</span>' : '') +
                        '</div>' +
                    '</div>' +
                    '<div class="cb2-apilog-detail-pane">' +
                        '<div class="cb2-apilog-detail-pane__head">' +
                            '<span class="dashicons dashicons-arrow-up-alt"></span> Request body / query' +
                        '</div>' +
                        '<pre class="cb2-apilog-detail-pane__code"><code>' +
                            escapeHtml(r.requestSummary || '(empty)') +
                        '</code></pre>' +
                    '</div>' +
                '</div>' +
            '</td></tr>';
        }

        function renderPage() {
            var total = lastRows.length;
            if (total === 0) {
                $table.innerHTML = '<tr><td colspan="7" class="cb2-apilog-empty">' +
                    '<em>No calls yet. When an external app hits /api/public/* with your cbt_pk_ token, the call lands here within seconds.</em>' +
                    '</td></tr>';
                if ($pagination) $pagination.hidden = true;
                return;
            }
            var pageCount = Math.max(1, Math.ceil(total / PAGE_SIZE));
            if (currentPage >= pageCount) currentPage = pageCount - 1;
            if (currentPage < 0) currentPage = 0;
            var start = currentPage * PAGE_SIZE;
            var slice = lastRows.slice(start, start + PAGE_SIZE);
            $table.innerHTML = slice.map(function (r, i) { return rowHtml(r, start + i); }).join('');

            if ($pagination) {
                $pagination.hidden = total <= PAGE_SIZE;
                if ($pageInfo) {
                    $pageInfo.textContent = 'Page ' + (currentPage + 1) + ' of ' + pageCount +
                        ' · showing ' + (start + 1) + '–' + Math.min(start + PAGE_SIZE, total) + ' of ' + total;
                }
                if ($prevBtn) $prevBtn.disabled = currentPage === 0;
                if ($nextBtn) $nextBtn.disabled = currentPage >= pageCount - 1;
            }
        }

        function renderRows(rows) {
            lastRows = rows || [];
            currentPage = 0;
            renderPage();
        }

        if ($prevBtn) $prevBtn.addEventListener('click', function () { currentPage--; renderPage(); });
        if ($nextBtn) $nextBtn.addEventListener('click', function () { currentPage++; renderPage(); });

        function fetchLog() {
            var params = new URLSearchParams();
            params.set('action', 'convertybot_public_api_log');
            params.set('nonce', (window.convertyBotAdmin && window.convertyBotAdmin.nonce) || '');
            if ($status && $status.value !== 'all') params.set('status', $status.value);
            if ($path && $path.value.trim()) params.set('path', $path.value.trim());
            params.set('limit', '100');

            var url = (window.ajaxurl || '/wp-admin/admin-ajax.php') + '?' + params.toString();
            $refresh && $refresh.setAttribute('disabled', 'disabled');
            fetch(url, { credentials: 'same-origin' })
                .then(function (r) { return r.json(); })
                .then(function (resp) {
                    if (!resp || !resp.success || !resp.data) {
                        $table.innerHTML = '<tr><td colspan="7" class="cb2-apilog-empty"><em>Failed to load. Check your API key and try again.</em></td></tr>';
                        return;
                    }
                    // resp.data is what /merchant/public-api-log returned. Its
                    // `rows` + `stats` live at the top level of that object.
                    var payload = resp.data;
                    renderStats(payload.stats);
                    renderRows(payload.rows || []);
                })
                .catch(function () {
                    $table.innerHTML = '<tr><td colspan="7" class="cb2-apilog-empty"><em>Network error. Retrying on next refresh.</em></td></tr>';
                })
                .finally(function () {
                    $refresh && $refresh.removeAttribute('disabled');
                });
        }

        // Auto-refresh with a 10 s cadence when toggle is on.
        function setAutoRefresh(on) {
            if (autoRefInterval) { clearInterval(autoRefInterval); autoRefInterval = null; }
            if (on) autoRefInterval = setInterval(fetchLog, 10000);
        }

        if ($refresh) $refresh.addEventListener('click', fetchLog);
        if ($status)  $status.addEventListener('change', fetchLog);
        if ($path) {
            var debounceT;
            $path.addEventListener('input', function () {
                clearTimeout(debounceT);
                debounceT = setTimeout(fetchLog, 400);
            });
        }
        if ($autoRef) $autoRef.addEventListener('change', function () { setAutoRefresh($autoRef.checked); });

        // Expand/collapse a row on click — delegated to document so it
        // survives re-renders.
        document.addEventListener('click', function (ev) {
            var row = ev.target.closest('.cb2-apilog-row');
            if (!row) return;
            var idx = row.getAttribute('data-apilog-row');
            var detail = document.querySelector('[data-apilog-detail="' + idx + '"]');
            if (!detail) return;
            var isOpen = detail.hasAttribute('hidden');
            if (isOpen) { detail.removeAttribute('hidden'); row.classList.add('is-expanded'); }
            else        { detail.setAttribute('hidden', 'hidden'); row.classList.remove('is-expanded'); }
        });

        // CSV export — the currently-loaded rows, not a fresh fetch.
        if ($export) $export.addEventListener('click', function () {
            if (!lastRows.length) { alert('No calls to export yet.'); return; }
            var cols = ['when', 'method', 'path', 'statusCode', 'durationMs', 'origin', 'ip', 'tokenFingerprint', 'requestBytes', 'responseBytes', 'errorMessage'];
            var csv = cols.join(',') + '\n';
            lastRows.forEach(function (r) {
                var row = [
                    (r.createdAt || r.timestamp || '').toString(),
                    r.method || '',
                    r.path || '',
                    r.statusCode || '',
                    r.durationMs == null ? '' : r.durationMs,
                    r.origin || '',
                    r.ip || '',
                    r.tokenFingerprint || '',
                    r.requestBytes == null ? '' : r.requestBytes,
                    r.responseBytes == null ? '' : r.responseBytes,
                    (r.errorMessage || '').replace(/"/g, '""'),
                ];
                csv += row.map(function (v) {
                    var s = String(v);
                    return /[",\n]/.test(s) ? '"' + s.replace(/"/g, '""') + '"' : s;
                }).join(',') + '\n';
            });
            var blob = new Blob([csv], { type: 'text/csv;charset=utf-8;' });
            var url = URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'convertybot-public-api-log-' + new Date().toISOString().slice(0, 10) + '.csv';
            document.body.appendChild(a);
            a.click();
            document.body.removeChild(a);
            URL.revokeObjectURL(url);
        });

        // Fetch once the Developer tab is actually activated (don't burn
        // a request on page load if the admin never clicks the tab).
        document.addEventListener('click', function (ev) {
            var tab = ev.target.closest('[data-tab="developer"]');
            if (tab) setTimeout(fetchLog, 100);
        });
        // Also fetch if the page already opens on the Developer tab via hash.
        if (window.location.hash === '#tab-developer') {
            setTimeout(fetchLog, 100);
        }
    })();

    document.addEventListener('click', function (ev) {
        // ─── Endpoint reference: expand/collapse row ───
        var endpointRow = ev.target.closest('.cb2-dev-endpoint-row');
        if (endpointRow) {
            var idx = endpointRow.getAttribute('data-endpoint-row');
            var detail = document.querySelector('[data-endpoint-detail="' + idx + '"]');
            if (detail) {
                var nowOpen = detail.hasAttribute('hidden');
                if (nowOpen) {
                    detail.removeAttribute('hidden');
                    endpointRow.classList.add('is-expanded');
                } else {
                    detail.setAttribute('hidden', 'hidden');
                    endpointRow.classList.remove('is-expanded');
                }
            }
            return;
        }

        // ─── Regenerate token ───
        var regenBtn = ev.target.closest('#cb-regen-token');
        if (regenBtn) {
            ev.preventDefault();
            if (regenBtn.disabled) return;
            var input = document.getElementById('public_api_token');
            if (!input) return;
            var existing = (input.value || '').trim();
            if (existing && !window.confirm('Generate a new token? Any external app currently using the old one will stop working until you update it there too.')) {
                return;
            }
            input.value = generatePublicToken();
            // Trigger jQuery change so the dirty-tracker in
            // admin-configuration.js sees it and shows the savebar.
            try {
                input.dispatchEvent(new Event('input', { bubbles: true }));
                input.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
            // Brief visual ack on the button.
            var icon = regenBtn.querySelector('.dashicons');
            var oldClass = icon ? icon.className : '';
            if (icon) icon.className = 'dashicons dashicons-yes';
            setTimeout(function () { if (icon && oldClass) icon.className = oldClass; }, 1200);
            return;
        }

        // ─── v2.3.3 — Custom branding media picker ───
        var pickBtn = ev.target.closest('[data-brand-pick]');
        if (pickBtn) {
            ev.preventDefault();
            if (pickBtn.disabled) return;
            var kind = pickBtn.getAttribute('data-brand-pick'); // 'avatar' or 'logo'
            if (!window.wp || !wp.media) {
                alert('WordPress Media Library is not available. Reload the page and try again.');
                return;
            }
            var frame = wp.media({
                title: kind === 'avatar'
                    ? 'Select a bot avatar'
                    : 'Select a header logo',
                button: { text: 'Use this image' },
                library: { type: 'image' },
                multiple: false,
            });
            frame.on('select', function () {
                var att = frame.state().get('selection').first().toJSON();
                var url = att.url;
                document.getElementById(kind === 'avatar' ? 'custom_avatar_url' : 'custom_logo_url').value = url;

                // Replace the preview placeholder/image.
                var preview = document.querySelector('[data-brand-preview="' + kind + '"]');
                if (preview) {
                    preview.innerHTML = '<img src="' + url.replace(/"/g, '&quot;') + '" alt="" data-brand-img="' + kind + '">';
                }

                // Enable the Remove button; fire change so dirty-tracker sees it.
                var removeBtn = document.querySelector('[data-brand-clear="' + kind + '"]');
                if (removeBtn) removeBtn.disabled = false;
                var hidden = document.getElementById(kind === 'avatar' ? 'custom_avatar_url' : 'custom_logo_url');
                try {
                    hidden.dispatchEvent(new Event('input', { bubbles: true }));
                    hidden.dispatchEvent(new Event('change', { bubbles: true }));
                } catch (e) {}
            });
            frame.open();
            return;
        }

        var clearBtn = ev.target.closest('[data-brand-clear]');
        if (clearBtn) {
            ev.preventDefault();
            if (clearBtn.disabled) return;
            var clearKind = clearBtn.getAttribute('data-brand-clear');
            var clearInput = document.getElementById(clearKind === 'avatar' ? 'custom_avatar_url' : 'custom_logo_url');
            if (!clearInput) return;
            clearInput.value = '';
            var clearPreview = document.querySelector('[data-brand-preview="' + clearKind + '"]');
            if (clearPreview) {
                clearPreview.innerHTML = clearKind === 'avatar'
                    ? '<div class="cb2-brand-card__placeholder"><span class="dashicons dashicons-businesswoman"></span><span>Default avatar</span></div>'
                    : '<div class="cb2-brand-card__placeholder"><span class="dashicons dashicons-images-alt2"></span><span>No logo</span></div>';
            }
            clearBtn.disabled = true;
            try {
                clearInput.dispatchEvent(new Event('input', { bubbles: true }));
                clearInput.dispatchEvent(new Event('change', { bubbles: true }));
            } catch (e) {}
            return;
        }

        var toggleBtn = ev.target.closest('[data-dev-toggle]');
        if (toggleBtn) {
            var which = toggleBtn.getAttribute('data-dev-toggle');
            var node = document.querySelector('[data-dev-key="' + which + '"]');
            if (!node) return;
            var copyBtn = document.querySelector('[data-dev-copy-source="' + which + '"]');
            var full = copyBtn ? copyBtn.getAttribute('data-full-key') : '';
            var masked = (full ? (full.slice(0, 12) + '••••••••' + full.slice(-4)) : node.textContent);
            var showing = toggleBtn.getAttribute('data-showing') === '1';
            if (showing) {
                node.textContent = masked;
                toggleBtn.setAttribute('data-showing', '0');
                toggleBtn.querySelector('.dashicons').className = 'dashicons dashicons-visibility';
            } else if (full) {
                node.textContent = full;
                toggleBtn.setAttribute('data-showing', '1');
                toggleBtn.querySelector('.dashicons').className = 'dashicons dashicons-hidden';
            }
            return;
        }

        var copyBtn2 = ev.target.closest('[data-dev-copy]');
        if (copyBtn2) {
            var full2 = copyBtn2.getAttribute('data-full-key') || '';
            if (!full2) return;
            var done = function () {
                var label = copyBtn2.querySelector('.dashicons');
                var orig = label ? label.className : '';
                if (label) label.className = 'dashicons dashicons-yes';
                setTimeout(function () { if (label && orig) label.className = orig; }, 1400);
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(full2).then(done).catch(function () {
                    window.prompt('Copy this key:', full2);
                });
            } else {
                window.prompt('Copy this key:', full2);
                done();
            }
        }
    });
})();
</script>

<?php
// Pass plan-feature info + tab strings to the JS module.
$config_js_data = array(
    'planSlug'       => $current_plan,
    'planFeatures'   => $enabled_features,
    'planEndpoint'   => '/merchant/plan',
    'tabs'           => array('appearance', 'voice', 'strategies', 'behavior', 'advanced', 'developer'),
    'strings'        => array(
        'unsaved'    => __('You have unsaved changes', 'convertybot'),
        'saving'     => __('Saving…', 'convertybot'),
        'saved'      => __('Settings saved', 'convertybot'),
        'saveError'  => __('Could not save settings. Try again.', 'convertybot'),
        'discardConfirm' => __('Discard your unsaved changes?', 'convertybot'),
    ),
);

// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safe JSON
wp_add_inline_script(
    'convertybot-admin-configuration',
    'var convertyBotConfig = ' . wp_json_encode($config_js_data) . ';',
    'before'
);
?>
