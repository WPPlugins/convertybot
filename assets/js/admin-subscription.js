/**
 * ConvertyBot — Admin Subscription page (V2.1 modern UI)
 *
 * Consumes GET /api/merchant/plan via a WP AJAX proxy and renders:
 *   - Hero current-plan card (plan name, status pill, billing date, portal CTA)
 *   - Usage progress cards (conversations + visitors) with 4-tier color bands
 *   - Quick stats line (coupons, total conversations, etc.)
 *   - Plans grid with segmented monthly/annual toggle + comparison matrix
 *   - Boost / packs cards with price-per-conversation framing
 *   - What's new (collapsible) changelog
 *
 * All cross-cutting config is provided via the `convertyBotSubscription`
 * global localized by subscription.php.
 *
 * Backwards-compat: `.cb-upgrade-btn`, `.cb-buy-pack-btn`, `.cb-open-portal-btn`
 * class hooks still work exactly as before.
 */

jQuery(document).ready(function ($) {
    'use strict';

    if (typeof convertyBotSubscription === 'undefined') {
        console.error('ConvertyBot: subscription config missing');
        return;
    }

    var cfg = convertyBotSubscription;
    var strings = cfg.strings || {};
    var featureLabels = cfg.featureLabels || {};
    var changelog = cfg.changelog || [];
    var planState = null;
    var currentInterval = 'monthly'; // driven by segmented toggle

    var PLAN_ORDER = ['free_trial', 'starter', 'growth', 'pro', 'business', 'enterprise'];

    // ======================================================================
    // Helpers
    // ======================================================================
    function escapeHtml(str) {
        if (str === null || str === undefined) { return ''; }
        return String(str)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function sprintf1(tpl, val) {
        if (!tpl) { return String(val); }
        if (tpl.indexOf('%s') !== -1) { return tpl.replace('%s', val); }
        if (tpl.indexOf('%d') !== -1) { return tpl.replace('%d', val); }
        return tpl + ' ' + val;
    }

    function planOrder(slug) {
        var idx = PLAN_ORDER.indexOf(slug);
        return idx < 0 ? 0 : idx;
    }

    function fmtNum(n) {
        if (n === null || n === undefined) { return '0'; }
        return Number(n).toLocaleString();
    }

    function fmtPrice(amount) {
        if (amount === null || amount === undefined) { return strings.customPricing || 'Custom'; }
        if (amount === 0) { return '$0'; }
        return '$' + Number(amount).toLocaleString();
    }

    /** Classify usage percentage into one of four severity buckets. */
    function severityForPct(pct) {
        if (pct >= 100) { return 'danger'; }
        if (pct >= 80)  { return 'warning'; }
        if (pct >= 50)  { return 'info'; }
        return 'success';
    }

    /** Return days between now and target date (string or Date). */
    function daysUntil(target) {
        if (!target) { return null; }
        var t = (target instanceof Date) ? target : new Date(target);
        if (isNaN(t.getTime())) { return null; }
        var diff = t.getTime() - Date.now();
        return Math.max(0, Math.ceil(diff / (1000 * 60 * 60 * 24)));
    }

    /** Format a status slug into a human pill label (i18n via strings). */
    function statusLabel(status) {
        switch ((status || '').toLowerCase()) {
            case 'active':    return strings.statusActive    || 'Active';
            case 'trial':
            case 'trialing':  return strings.statusTrialing  || 'Trialing';
            case 'past_due':  return strings.statusPastDue   || 'Past due';
            case 'expired':   return strings.statusExpired   || 'Expired';
            case 'cancelled':
            case 'canceled':  return strings.statusCancelled || 'Cancelled';
            default:          return status || '';
        }
    }
    function statusPillClass(status) {
        switch ((status || '').toLowerCase()) {
            case 'active':    return 'cb2-pill--active';
            case 'trial':
            case 'trialing':  return 'cb2-pill--trialing';
            case 'past_due':  return 'cb2-pill--pastdue';
            case 'expired':   return 'cb2-pill--expired';
            case 'cancelled':
            case 'canceled':  return 'cb2-pill--cancelled';
            default:          return '';
        }
    }
    function statusPillIcon(status) {
        switch ((status || '').toLowerCase()) {
            case 'active':   return 'dashicons-yes';
            case 'trial':
            case 'trialing': return 'dashicons-clock';
            case 'past_due': return 'dashicons-warning';
            case 'expired':
            case 'cancelled':
            case 'canceled': return 'dashicons-dismiss';
            default:         return 'dashicons-info';
        }
    }

    function buildCatalogueMap(list) {
        var map = {};
        (list || []).forEach(function (t) { map[t.slug] = t; });
        return map;
    }

    // ======================================================================
    // Modal
    // ======================================================================
    function showModal(type, title, message, onClose) {
        var modal = $('#subscription-modal');
        if (!modal.length) {
            window.alert(title + '\n\n' + message);
            if (typeof onClose === 'function') { onClose(); }
            return;
        }
        var icon = modal.find('.modal-icon');
        var iconSpan = icon.find('.dashicons');

        icon.removeClass('success error confirm').addClass(type);
        if (type === 'success') {
            iconSpan.removeClass().addClass('dashicons dashicons-yes-alt');
        } else if (type === 'error') {
            iconSpan.removeClass().addClass('dashicons dashicons-warning');
        } else {
            iconSpan.removeClass().addClass('dashicons dashicons-info');
        }

        modal.find('.modal-title').text(title);
        modal.find('.modal-message').text(message);
        modal.find('.modal-plan-details').empty().hide();
        modal.find('.modal-buttons').hide();
        modal.find('.modal-ok-btn').show();
        modal.addClass('show');

        modal.find('.modal-ok-btn').off('click').on('click', function () {
            modal.removeClass('show');
            if (typeof onClose === 'function') { onClose(); }
        });
        modal.find('.modal-overlay').off('click').on('click', function () {
            modal.removeClass('show');
        });
    }

    // ======================================================================
    // 1. HERO
    // ======================================================================
    function renderHero(state) {
        var plan     = state.plan || {};
        var slug     = plan.plan || cfg.seedPlan || 'free_trial';
        var status   = plan.status || cfg.seedStatus || 'trial';
        var tierMeta = state.catalogueMap[slug] || {};
        var name     = plan.planDisplayName
                    || tierMeta.name
                    || slug.replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });

        // v2.3.0 — the API nests billing under `plan.billing` (see
        // PlanService.toPlanState). Earlier code only checked top-level
        // fields, so the "Next billing" line silently disappeared for every
        // active plan. Read from both shapes so we stay compatible even if
        // a future API version flattens them.
        var billing    = plan.billing || {};
        var interval   = (billing.interval || plan.billingInterval || plan.interval || '').toLowerCase();
        var intervalLabel = interval === 'yearly' || interval === 'year' || interval === 'annual'
            ? (strings.perYear || '/yr') : (strings.perMonth || '/mo');

        var nextBilling = billing.nextBillingDate
                       || billing.currentPeriodEnd
                       || plan.nextBillingDate
                       || plan.currentPeriodEnd
                       || plan.trialEndsAt
                       || null;
        var periodStart = billing.currentPeriodStart || plan.currentPeriodStart || null;
        var nextDays    = daysUntil(nextBilling);
        var nextLabel   = '';
        if (nextBilling) {
            var d = new Date(nextBilling);
            if (!isNaN(d.getTime())) {
                nextLabel = d.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
            }
        }
        var periodStartLabel = '';
        if (periodStart) {
            var ps = new Date(periodStart);
            if (!isNaN(ps.getTime())) {
                periodStartLabel = ps.toLocaleDateString(undefined, { month: 'short', day: 'numeric', year: 'numeric' });
            }
        }

        var isTrial = (status || '').toLowerCase().indexOf('trial') === 0;
        var metaLabel = isTrial ? (strings.trialEndsIn ? strings.trialEndsIn.replace('%s', '') : 'Trial ends')
                                : (strings.nextBilling || 'Next billing');
        var color = tierMeta.color || '#3b5bff';

        var html = ''
            + '<div class="cb2-hero__grid">'
            +   '<div>'
            +     '<div class="cb2-hero__eyebrow">'
            +       '<span class="dashicons dashicons-star-filled"></span> '
            +       escapeHtml(strings.currentPlan || 'Current plan')
            +     '</div>'
            +     '<div class="cb2-hero__plan">'
            +       '<h2 class="cb2-hero__plan-name" id="cb-hero-title">' + escapeHtml(name) + '</h2>'
            +       '<span class="cb2-hero__tier-chip" style="color:' + escapeHtml(color) + '">'
            +         '<span class="cb2-hero__tier-chip-dot"></span> ' + escapeHtml(slug.replace(/_/g, ' '))
            +       '</span>'
            +     '</div>'
            +     '<div class="cb2-hero__status-row">'
            +       '<span class="cb2-pill ' + statusPillClass(status) + '">'
            +         '<span class="dashicons ' + statusPillIcon(status) + '"></span> '
            +         escapeHtml(statusLabel(status))
            +       '</span>'
            +       (interval ? '<span class="cb2-pill"><span class="dashicons dashicons-calendar-alt"></span> '
                              + escapeHtml(intervalLabel.replace(/^\//, '').toUpperCase()) + '</span>' : '')
            +     '</div>'
            +   '</div>'
            +   '<div class="cb2-hero__meta">'
            +     (nextLabel
                    ? '<div class="cb2-hero__meta-row">'
                    +   '<span class="dashicons dashicons-calendar-alt"></span>'
                    +   '<span class="cb2-hero__meta-label">' + escapeHtml(metaLabel) + ':</span>'
                    +   '<span class="cb2-hero__meta-value">' + escapeHtml(nextLabel)
                    +     (nextDays !== null ? ' (' + nextDays + ' ' + escapeHtml(strings.days || 'days') + ')' : '')
                    +   '</span>'
                    + '</div>'
                    : '')
            +     (periodStartLabel && !isTrial
                    ? '<div class="cb2-hero__meta-row">'
                    +   '<span class="dashicons dashicons-clock"></span>'
                    +   '<span class="cb2-hero__meta-label">' + escapeHtml(strings.currentPeriod || 'Current period started') + ':</span>'
                    +   '<span class="cb2-hero__meta-value">' + escapeHtml(periodStartLabel) + '</span>'
                    + '</div>'
                    : '')
            +     (plan.paymentMethod
                    ? '<div class="cb2-hero__meta-row">'
                    +   '<span class="dashicons dashicons-admin-network"></span>'
                    +   '<span class="cb2-hero__meta-label">Payment:</span>'
                    +   '<span class="cb2-hero__meta-value">' + escapeHtml(plan.paymentMethod) + '</span>'
                    + '</div>'
                    : '')
            +   '</div>'
            +   '<div class="cb2-hero__actions">'
            +     '<button type="button" class="cb2-btn cb2-btn--primary cb-open-portal-btn">'
            +       '<span class="dashicons dashicons-admin-generic"></span> '
            +       escapeHtml(strings.manageBilling || 'Manage billing')
            +     '</button>'
            +     '<a href="#cb-plans-grid" class="cb2-btn cb2-btn--ghost">'
            +       '<span class="dashicons dashicons-arrow-up-alt"></span> '
            +       escapeHtml(strings.upgrade || 'Upgrade')
            +     '</a>'
            +   '</div>'
            + '</div>';

        $('#cb-hero').html(html);
    }

    // ======================================================================
    // 2. USAGE
    // ======================================================================
    function renderUsageCard(opts) {
        // opts: { label, used, limit, extraFromPacks, resetHint, icon }
        var limit = opts.limit;
        var pct = 0;
        var isUnlimited = (limit === -1 || limit === null || limit === undefined);
        if (!isUnlimited && limit > 0) {
            pct = Math.min(100, Math.round((Number(opts.used || 0) / limit) * 100));
        }
        var severity = severityForPct(pct);

        var numbers;
        if (isUnlimited) {
            numbers = ''
                + '<span class="cb2-usage-card__used">' + fmtNum(opts.used) + '</span>'
                + '<span class="cb2-usage-card__unlimited">' + escapeHtml(strings.unlimited || 'Unlimited') + '</span>';
        } else {
            numbers = ''
                + '<span class="cb2-usage-card__used">' + fmtNum(opts.used) + '</span>'
                + '<span class="cb2-usage-card__sep">/</span>'
                + '<span class="cb2-usage-card__limit">' + fmtNum(limit) + '</span>'
                + (opts.extraFromPacks > 0
                    ? '<span class="cb2-usage-card__pack-extra">' + escapeHtml(sprintf1(strings.packsAddendum || '+%s from packs', fmtNum(opts.extraFromPacks))) + '</span>'
                    : '');
        }

        var progressHtml = '';
        if (!isUnlimited) {
            progressHtml = '<div class="cb2-progress">'
                         +   '<div class="cb2-progress__fill is-' + severity + '" style="width:' + pct + '%"></div>'
                         + '</div>';
        }

        return ''
            + '<div class="cb2-usage-card">'
            +   '<div class="cb2-usage-card__head">'
            +     '<span class="cb2-usage-card__label">'
            +       '<span class="dashicons ' + escapeHtml(opts.icon || 'dashicons-format-chat') + '"></span> '
            +       escapeHtml(opts.label)
            +     '</span>'
            +     (isUnlimited ? '' : '<span class="cb2-usage-card__pct is-' + severity + '">' + pct + '%</span>')
            +   '</div>'
            +   '<div class="cb2-usage-card__numbers">' + numbers + '</div>'
            +   progressHtml
            +   '<div class="cb2-usage-card__foot">'
            +     '<span>' + escapeHtml(opts.resetHint || '') + '</span>'
            +     (opts.extra || '')
            +   '</div>'
            + '</div>';
    }

    function renderUsage(state) {
        var plan = state.plan || {};
        // v2.3.2 — PlanState from /merchant/plan returns counters under
        // `quota` with the canonical field names
        // `conversationsLimit/conversationsUsed/extraConversations/
        //  visitorsLimit/visitorsUsed`. The earlier code read
        // `quota.conversationsPerMonth` + `plan.usage.conversationsThisMonth`
        // which don't exist in the payload, so the card always showed
        // `0 UNLIMITED` regardless of the real plan cap and real usage.
        var quota = plan.quota || {};

        var convUsed    = Number(quota.conversationsUsed || 0);
        var convLimit   = (quota.conversationsLimit !== undefined)
                            ? quota.conversationsLimit
                            : (plan.limits && plan.limits.conversationsPerMonth);
        var convExtra   = Number(quota.extraConversations || 0);

        var visUsed     = Number(quota.visitorsUsed || 0);
        var visLimit    = (quota.visitorsLimit !== undefined)
                            ? quota.visitorsLimit
                            : (plan.limits && plan.limits.visitorsPerMonth);

        // Reset hint
        var resetHint = '';
        var resetDays = daysUntil(plan.quotaResetsAt || plan.periodEnd || plan.currentPeriodEnd);
        if (resetDays !== null) {
            resetHint = resetDays === 0
                ? (strings.resetsToday || 'Resets today')
                : sprintf1(strings.resetsIn || 'Resets in %s', resetDays + ' ' + (strings.days || 'days'));
        }

        var html = ''
            + renderUsageCard({
                label: strings.conversations || 'Conversations',
                used: convUsed, limit: convLimit, extraFromPacks: convExtra,
                resetHint: resetHint, icon: 'dashicons-format-chat',
            })
            + renderUsageCard({
                label: strings.visitors || 'Visitors analysed',
                used: visUsed, limit: visLimit, extraFromPacks: 0,
                resetHint: resetHint, icon: 'dashicons-groups',
            });

        $('#cb-usage-grid').html(html);

        // v2.3.2 — PlanState exposes these under `plan.stats`, not a `usage`
        // bag. Earlier code referenced an undefined `usage` variable which
        // threw ReferenceError and wiped the whole render. Field names on
        // stats: `couponsGeneratedThisMonth`, `conversionsThisMonth`,
        // `totalConversationsLifetime`. We also fall back to the legacy
        // `usage.*` shape in case a future API version flattens them.
        var stats = plan.stats || {};
        var legacyUsage = plan.usage || {};
        var couponsCnt     = (stats.couponsGeneratedThisMonth != null) ? stats.couponsGeneratedThisMonth : legacyUsage.couponsThisMonth;
        var conversionsCnt = (stats.conversionsThisMonth       != null) ? stats.conversionsThisMonth     : legacyUsage.conversionsThisMonth;
        var totalCnt       = (stats.totalConversationsLifetime != null) ? stats.totalConversationsLifetime : legacyUsage.totalConversations;

        var qs = [];
        if (couponsCnt != null) {
            qs.push('<span class="cb2-quickstat"><span class="dashicons dashicons-tag"></span> '
                + escapeHtml(strings.couponsThisMonth || 'Coupons generated') + ': <strong>' + fmtNum(couponsCnt) + '</strong></span>');
        }
        if (conversionsCnt != null) {
            qs.push('<span class="cb2-quickstat"><span class="dashicons dashicons-chart-line"></span> '
                + escapeHtml(strings.conversionsThisMonth || 'Conversions') + ': <strong>' + fmtNum(conversionsCnt) + '</strong></span>');
        }
        if (totalCnt != null) {
            qs.push('<span class="cb2-quickstat"><span class="dashicons dashicons-format-chat"></span> '
                + escapeHtml(strings.totalConversations || 'Total conversations') + ': <strong>' + fmtNum(totalCnt) + '</strong></span>');
        }
        $('#cb-quickstats').html(qs.length ? qs.join('') : '');
    }

    // ======================================================================
    // 3. PLANS GRID
    // ======================================================================
    function renderPlansGrid(state) {
        // v2.2.3 — interval-aware current-plan matching.
        // A card represents a (tier, interval) combo. The "current plan" CTA
        // lights up only when BOTH match what the merchant is actually paying
        // for. Same tier but different interval => upgrade (→ yearly saves
        // 20%) or downgrade (→ monthly). Previously we matched on tier only,
        // which made Starter-monthly users think their Starter-yearly option
        // was their current plan.
        var viewInterval = (currentInterval === 'yearly') ? 'yearly' : 'monthly';
        var isYearly     = (viewInterval === 'yearly');
        var currentSlug  = (state.plan && state.plan.plan) || cfg.seedPlan;
        var currentInt   = (state.plan && state.plan.billing && state.plan.billing.interval)
                           || (state.plan && state.plan.interval)
                           || 'monthly';
        // Normalise Stripe's 'month'/'year' → 'monthly'/'yearly'.
        if (currentInt === 'month') currentInt = 'monthly';
        if (currentInt === 'year')  currentInt = 'yearly';
        var currentIdx  = planOrder(currentSlug);
        var $grid       = $('#cb-plans-grid').empty();

        (state.catalogue || []).forEach(function (tier) {
            var idx        = planOrder(tier.slug);
            var price      = isYearly ? tier.yearly : tier.monthly;
            var isCustom   = !!tier.custom || price === null || price === undefined;
            var color      = tier.color || '#3b5bff';

            // (tier, interval)-aware state.
            var sameTier        = tier.slug === currentSlug;
            var sameInterval    = viewInterval === currentInt;
            var isCurrent       = sameTier && sameInterval;
            var isIntervalSwap  = sameTier && !sameInterval;   // e.g. monthly user viewing yearly card of same tier
            var isTierUpgrade   = idx > currentIdx;
            var isTierDowngrade = idx < currentIdx && !isCustom;
            var isDowngrade     = (isIntervalSwap && viewInterval === 'monthly') || isTierDowngrade;
            // v2.2.4 — Free Trial is ONE-SHOT onboarding. It can never be
            // "chosen" once the shop has moved past it (either exhausted the
            // 100 lifetime conversations or upgraded to any paid plan).
            // Only stays enabled when the shop is literally still on trial.
            var isFreeTrialCard = tier.slug === 'free_trial';
            var freeTrialLocked = isFreeTrialCard && currentSlug !== 'free_trial';

            // Price block
            var priceHtml;
            if (isCustom) {
                priceHtml = '<div class="cb2-plan-card__price cb2-plan-card__price--custom">'
                          +   '<div class="cb2-plan-card__price-row">'
                          +     '<span class="cb2-plan-card__amount">' + escapeHtml(strings.customPricing || 'Custom') + '</span>'
                          +   '</div>'
                          +   '<span class="cb2-plan-card__price-sub">' + escapeHtml('Tailored to your scale') + '</span>'
                          + '</div>';
            } else if (price === 0) {
                priceHtml = '<div class="cb2-plan-card__price">'
                          +   '<div class="cb2-plan-card__price-row">'
                          +     '<span class="cb2-plan-card__currency">$</span>'
                          +     '<span class="cb2-plan-card__amount">0</span>'
                          +     '<span class="cb2-plan-card__period">' + escapeHtml(strings.perMonth || '/mo') + '</span>'
                          +   '</div>'
                          +   '<span class="cb2-plan-card__price-sub">Free for 14 days</span>'
                          + '</div>';
            } else {
                // v2.0 — show the full period total as the headline price
                // (e.g. "$182/yr" not "$15/mo") with the opposite-interval
                // rate as subtitle. Standard SaaS pricing UX.
                var monthly = tier.monthly || 0;
                var yearly  = tier.yearly  || (monthly * 12);
                var headlineAmount, headlinePeriod, subtitleText;
                if (isYearly) {
                    headlineAmount = fmtNum(yearly);
                    headlinePeriod = strings.perYear || '/yr';
                    var monthlyEquiv = (yearly / 12);
                    var savings      = Math.max(0, (monthly * 12) - yearly);
                    subtitleText = 'Just $' + (monthlyEquiv >= 10 ? fmtNum(Math.round(monthlyEquiv * 100) / 100) : monthlyEquiv.toFixed(2)) +
                                   '/mo' + (savings > 0 ? ' — save $' + fmtNum(savings) + '/yr' : '');
                } else {
                    headlineAmount = fmtNum(monthly);
                    headlinePeriod = strings.perMonth || '/mo';
                    subtitleText = 'or $' + fmtNum(yearly) + '/yr (save 20%)';
                }
                priceHtml = '<div class="cb2-plan-card__price">'
                          +   '<div class="cb2-plan-card__price-row">'
                          +     '<span class="cb2-plan-card__currency">$</span>'
                          +     '<span class="cb2-plan-card__amount">' + headlineAmount + '</span>'
                          +     '<span class="cb2-plan-card__period">' + escapeHtml(headlinePeriod) + '</span>'
                          +   '</div>'
                          +   '<span class="cb2-plan-card__price-sub">' + escapeHtml(subtitleText) + '</span>'
                          + '</div>';
            }

            // CTA
            var cta;
            if (isCustom) {
                cta = '<a class="cb2-btn cb2-btn--primary" href="mailto:sales@convertybot.com?subject=Enterprise%20inquiry">'
                    +   '<span class="dashicons dashicons-email"></span> '
                    +   escapeHtml(strings.contactSales || 'Contact sales')
                    + '</a>';
            } else if (freeTrialLocked) {
                // v2.2.4 — Free Trial is one-shot. Lock the card with a clear
                // "trial used" message so merchants know they can't go back.
                cta = '<button class="cb2-btn cb2-btn--secondary is-disabled" disabled '
                    +   'title="' + escapeHtml(strings.freeTrialLockedTooltip || 'Free Trial is only available to new shops.') + '">'
                    +   '<span class="dashicons dashicons-lock"></span> '
                    +   escapeHtml(strings.freeTrialLocked || 'Trial used')
                    + '</button>';
            } else if (isCurrent) {
                cta = '<button class="cb2-btn cb2-btn--secondary is-disabled" disabled>'
                    +   '<span class="dashicons dashicons-yes"></span> '
                    +   escapeHtml(strings.currentPlan || 'Current plan')
                    + '</button>';
            } else if (isIntervalSwap) {
                // Same tier, different billing interval — switching is the action.
                if (viewInterval === 'yearly') {
                    cta = '<button class="cb2-btn cb2-btn--primary cb-upgrade-btn" '
                        +   'data-plan="' + escapeHtml(tier.slug) + '" data-interval="' + viewInterval + '">'
                        +   '<span class="dashicons dashicons-arrow-up-alt"></span> '
                        +   escapeHtml(strings.switchToYearly || 'Switch to yearly (save 20%)')
                        + '</button>';
                } else {
                    cta = '<button class="cb2-btn cb2-btn--ghost cb-upgrade-btn" '
                        +   'data-plan="' + escapeHtml(tier.slug) + '" data-interval="' + viewInterval + '">'
                        +   escapeHtml(strings.switchToMonthly || 'Switch to monthly')
                        + '</button>';
                }
            } else if (isDowngrade) {
                cta = '<button class="cb2-btn cb2-btn--ghost cb-upgrade-btn" data-plan="' + escapeHtml(tier.slug) + '" data-interval="' + viewInterval + '">'
                    +   escapeHtml(strings.downgrade || 'Downgrade')
                    + '</button>';
            } else {
                cta = '<button class="cb2-btn cb2-btn--primary cb-upgrade-btn" data-plan="' + escapeHtml(tier.slug) + '" data-interval="' + viewInterval + '">'
                    +   '<span class="dashicons dashicons-arrow-up-alt"></span> '
                    +   escapeHtml(strings.upgrade || 'Upgrade')
                    + '</button>';
            }

            // Ribbon
            var ribbon = '';
            if (isCurrent) {
                ribbon = '<span class="cb2-plan-card__ribbon cb2-plan-card__ribbon--current">' + escapeHtml(strings.currentPlan || 'Current') + '</span>';
            } else if (tier.highlight) {
                ribbon = '<span class="cb2-plan-card__ribbon">' + escapeHtml(strings.recommended || 'Recommended') + '</span>';
            }

            // Feature bullets
            var bullets = buildFeatureBullets(tier);

            var cls = 'cb2-plan-card';
            if (isCurrent) { cls += ' cb2-plan-card--current'; }
            if (tier.highlight && !isCurrent) { cls += ' cb2-plan-card--highlight'; }
            if (isDowngrade) { cls += ' cb2-plan-card--downgrade'; }
            if (freeTrialLocked) { cls += ' cb2-plan-card--locked'; }

            var cardHtml = ''
                + '<div class="' + cls + '" data-plan="' + escapeHtml(tier.slug) + '" style="--cb2-plan-color:' + escapeHtml(color) + '">'
                +   ribbon
                +   '<div class="cb2-plan-card__head">'
                +     '<span class="cb2-plan-card__tier">'
                +       '<span class="cb2-plan-card__tier-dot"></span> ' + escapeHtml(tier.slug.replace(/_/g, ' '))
                +     '</span>'
                +     '<h3 class="cb2-plan-card__name">' + escapeHtml(tier.name) + '</h3>'
                +   '</div>'
                +   priceHtml
                +   '<ul class="cb2-plan-card__features">' + bullets + '</ul>'
                +   '<div class="cb2-plan-card__cta">' + cta + '</div>'
                + '</div>';

            $grid.append(cardHtml);
        });

        // Also refresh the comparison matrix
        renderMatrix(state);
    }

    function buildFeatureBullets(tier) {
        if (Array.isArray(tier.bullets) && tier.bullets.length) {
            return tier.bullets.slice(0, 6).map(function (b) {
                return '<li><span class="dashicons dashicons-yes"></span> ' + escapeHtml(b) + '</li>';
            }).join('');
        }
        var bullets = [];
        if (tier.quota && tier.quota.conversationsPerMonth != null) {
            var c = tier.quota.conversationsPerMonth;
            bullets.push((c === -1 ? (strings.unlimited || 'Unlimited') : fmtNum(c)) + ' conversations / month');
        }
        if (tier.proactiveStrategies && tier.proactiveStrategies.length) {
            bullets.push(tier.proactiveStrategies.length + ' proactive strategies');
        }
        if (!bullets.length && tier.slug === 'enterprise') {
            bullets.push('Dedicated infrastructure');
            bullets.push('White-label & SLA');
        }
        return bullets.map(function (b) {
            return '<li><span class="dashicons dashicons-yes"></span> ' + escapeHtml(b) + '</li>';
        }).join('');
    }

    function renderMatrix(state) {
        var catalogue = state.catalogue || [];
        if (!catalogue.length) {
            $('#cb-matrix-body').empty();
            return;
        }
        var currentSlug = (state.plan && state.plan.plan) || cfg.seedPlan;

        // Header row
        var header = '<tr><th>' + escapeHtml(strings.featureMatrixTitle || 'Feature') + '</th>';
        catalogue.forEach(function (t) {
            var cls = (t.slug === currentSlug) ? ' class="is-current-col"' : '';
            header += '<th' + cls + '>' + escapeHtml(t.name) + '</th>';
        });
        header += '</tr>';

        var rows = '';
        Object.keys(featureLabels).forEach(function (key) {
            rows += '<tr><td>' + escapeHtml(featureLabels[key]) + '</td>';
            catalogue.forEach(function (t) {
                var on = t.features && t.features[key];
                var cls = (t.slug === currentSlug) ? ' is-current-col' : '';
                cls += on ? ' is-yes' : ' is-no';
                rows += '<td class="' + cls.trim() + '">' + (on
                    ? '<span class="dashicons dashicons-yes"></span>'
                    : '<span class="dashicons dashicons-minus"></span>') + '</td>';
            });
            rows += '</tr>';
        });

        var html = '<table class="cb2-matrix-table"><thead>' + header + '</thead><tbody>' + rows + '</tbody></table>';
        $('#cb-matrix-body').html(html);
    }

    // ======================================================================
    // 4. PACKS
    // ======================================================================
    function renderPacks(state) {
        var $grid = $('#cb-packs-grid').empty();
        var packs = state.packs || [];
        packs.forEach(function (pack, idx) {
            var count = Number(pack.conversations || 0);
            var price = Number(pack.price || 0);
            var perConv = count > 0 ? (price / count) : 0;
            var perConvLabel = perConv > 0 ? '$' + perConv.toFixed(perConv < 0.1 ? 3 : 2) : '';

            var isFeatured = idx === 1; // middle pack highlighted by convention
            var ribbon = isFeatured ? '<span class="cb2-pack-card__ribbon">Best value</span>' : '';

            $grid.append(''
                + '<div class="cb2-pack-card' + (isFeatured ? ' cb2-pack-card--featured' : '') + '">'
                +   ribbon
                +   '<div class="cb2-pack-card__label">Top-up pack</div>'
                +   '<div class="cb2-pack-card__count">' + fmtNum(count) + '<span class="cb2-pack-card__count-suffix">' + escapeHtml(strings.conversationsSuffix || 'conversations') + '</span></div>'
                +   '<div class="cb2-pack-card__price-row">'
                +     '<span class="cb2-pack-card__price">' + fmtPrice(price) + '</span>'
                +     '<span class="cb2-pack-card__price-period">one-time</span>'
                +   '</div>'
                +   '<div class="cb2-pack-card__per-conv">' + escapeHtml(sprintf1(strings.perConversation || '%s / conversation', perConvLabel)) + '</div>'
                +   '<div class="cb2-pack-card__cta">'
                +     '<button type="button" class="cb2-btn cb2-btn--primary cb-buy-pack-btn" data-pack="' + escapeHtml(pack.slug) + '">'
                +       '<span class="dashicons dashicons-cart"></span> '
                +       escapeHtml(strings.buyNow || 'Buy now')
                +     '</button>'
                +   '</div>'
                + '</div>'
            );
        });
    }

    // ======================================================================
    // 5. WHAT'S NEW
    // ======================================================================
    function renderWhatsNew() {
        if (!changelog.length) {
            $('#cb-whatsnew-list').parent().hide();
            return;
        }
        var html = '';
        changelog.forEach(function (entry) {
            html += '<li class="cb2-whatsnew__entry">'
                 +   '<div class="cb2-whatsnew__entry-head">'
                 +     '<span class="cb2-whatsnew__version">v' + escapeHtml(entry.version) + '</span>'
                 +     '<span class="cb2-whatsnew__entry-title">' + escapeHtml(entry.title) + '</span>'
                 +     (entry.date ? '<span class="cb2-whatsnew__date">' + escapeHtml(entry.date) + '</span>' : '')
                 +   '</div>'
                 +   '<ul class="cb2-whatsnew__notes">'
                 +     (entry.notes || []).map(function (n) { return '<li>' + escapeHtml(n) + '</li>'; }).join('')
                 +   '</ul>'
                 + '</li>';
        });
        $('#cb-whatsnew-list').html(html);
    }

    // ======================================================================
    // Data fetch + render
    // ======================================================================
    function fetchPlan() {
        return $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_get_plan',
                nonce: cfg.nonce,
            },
        });
    }

    function renderAll(state) {
        renderHero(state);
        renderUsage(state);
        renderPlansGrid(state);
        renderPacks(state);
        renderWhatsNew();
    }

    function renderFromFallback() {
        var state = {
            plan: {
                plan: cfg.seedPlan || 'free_trial',
                status: cfg.seedStatus || 'trial',
                features: {},
                enabledStrategies: ['ghost'],
                quota: {},
                usage: {},
            },
            catalogue: cfg.fallbackCatalogue,
            packs:     cfg.fallbackPacks,
        };
        state.catalogueMap = buildCatalogueMap(state.catalogue);
        planState = state;
        renderAll(state);
    }

    function loadAndRender() {
        fetchPlan()
            .done(function (resp) {
                if (!resp || !resp.success || !resp.data) {
                    renderFromFallback();
                    return;
                }
                var data = resp.data;
                var state = {
                    plan:      data.plan || {},
                    catalogue: (data.catalogue && data.catalogue.length) ? data.catalogue : cfg.fallbackCatalogue,
                    packs:     (data.packs && data.packs.length) ? data.packs : cfg.fallbackPacks,
                };
                state.catalogueMap = buildCatalogueMap(state.catalogue);
                planState = state;
                renderAll(state);
            })
            .fail(function (xhr) {
                console.warn('ConvertyBot: /merchant/plan failed', xhr);
                renderFromFallback();
            });
    }

    // ======================================================================
    // Event wiring
    // ======================================================================

    // Segmented monthly/annual toggle
    $(document).on('click', '.cb2-segmented__opt', function () {
        var $btn = $(this);
        if ($btn.hasClass('is-active')) { return; }
        var period = $btn.data('period');
        $btn.siblings('.cb2-segmented__opt').removeClass('is-active').attr('aria-selected', 'false');
        $btn.addClass('is-active').attr('aria-selected', 'true');
        currentInterval = (period === 'yearly') ? 'yearly' : 'monthly';

        // Keep the hidden checkbox in sync for any legacy consumers
        $('#cb-billing-period-toggle').prop('checked', currentInterval === 'yearly');

        if (planState) { renderPlansGrid(planState); }
    });

    // Legacy: old checkbox toggle still works
    $(document).on('change', '#cb-billing-period-toggle', function () {
        var isYearly = $(this).is(':checked');
        currentInterval = isYearly ? 'yearly' : 'monthly';
        $('.cb2-segmented__opt').removeClass('is-active').attr('aria-selected', 'false');
        $('.cb2-segmented__opt[data-period="' + currentInterval + '"]')
            .addClass('is-active').attr('aria-selected', 'true');
        if (planState) { renderPlansGrid(planState); }
    });

    // Upgrade / Downgrade
    $(document).on('click', '.cb-upgrade-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var plan = $btn.data('plan');
        var interval = $btn.data('interval') || currentInterval || 'monthly';
        if (!plan) { return; }

        var original = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> ' + (strings.processing || 'Processing…'));

        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_merchant_checkout',
                nonce: cfg.nonce,
                plan: plan,
                interval: interval,
                successUrl: cfg.successUrl,
                cancelUrl: cfg.cancelUrl,
            },
        }).done(function (resp) {
            if (resp && resp.success && resp.data && resp.data.url) {
                window.location.href = resp.data.url;
            } else {
                var msg = (resp && resp.data && resp.data.error) || (strings.failedToCheckout || 'Failed to start checkout.');
                showModal('error', strings.error || 'Error', msg);
                $btn.prop('disabled', false).html(original);
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) || (strings.failedToCheckout || 'Failed to start checkout.');
            showModal('error', strings.error || 'Error', msg);
            $btn.prop('disabled', false).html(original);
        });
    });

    // Buy pack
    $(document).on('click', '.cb-buy-pack-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var pack = $btn.data('pack');
        if (!pack) { return; }

        var original = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> ' + (strings.processing || 'Processing…'));

        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_merchant_checkout',
                nonce: cfg.nonce,
                pack: pack,
                successUrl: cfg.successUrl,
                cancelUrl: cfg.cancelUrl,
            },
        }).done(function (resp) {
            if (resp && resp.success && resp.data && resp.data.url) {
                window.location.href = resp.data.url;
            } else {
                var msg = (resp && resp.data && resp.data.error) || (strings.failedToCheckout || 'Failed to start checkout.');
                showModal('error', strings.error || 'Error', msg);
                $btn.prop('disabled', false).html(original);
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) || (strings.failedToCheckout || 'Failed to start checkout.');
            showModal('error', strings.error || 'Error', msg);
            $btn.prop('disabled', false).html(original);
        });
    });

    // Open customer portal
    $(document).on('click', '.cb-open-portal-btn', function (e) {
        e.preventDefault();
        var $btn = $(this);
        var original = $btn.html();
        $btn.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> ' + (strings.loading || 'Loading…'));

        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: {
                action: 'convertybot_merchant_portal',
                nonce: cfg.nonce,
                returnUrl: cfg.returnUrl,
            },
        }).done(function (resp) {
            if (resp && resp.success && resp.data && resp.data.url) {
                window.location.href = resp.data.url;
            } else {
                var msg = (resp && resp.data && resp.data.error) || (strings.failedToOpenPortal || 'Failed to open portal.');
                showModal('error', strings.error || 'Error', msg);
                $btn.prop('disabled', false).html(original);
            }
        }).fail(function (xhr) {
            var msg = (xhr.responseJSON && xhr.responseJSON.data && xhr.responseJSON.data.error) || (strings.failedToOpenPortal || 'Failed to open portal.');
            showModal('error', strings.error || 'Error', msg);
            $btn.prop('disabled', false).html(original);
        });
    });

    // Copy API key
    $(document).on('click', '#copy-api-key', function () {
        var apiKey = $('#api-key-field').val();
        var button = $(this);
        var originalText = button.html();

        function showCopied() {
            button.html('<span class="dashicons dashicons-yes"></span> ' + (strings.copied || 'Copied!'));
            button.css('background', 'var(--cb2-success)');
            setTimeout(function () {
                button.html(originalText);
                button.css('background', '');
            }, 1800);
        }

        if (navigator.clipboard && navigator.clipboard.writeText) {
            navigator.clipboard.writeText(apiKey).then(showCopied).catch(function () {
                showModal('error', strings.error || 'Error', strings.failedToCopyApiKey || 'Failed to copy');
            });
        } else {
            var tempInput = $('<input>');
            $('body').append(tempInput);
            tempInput.val(apiKey).select();
            document.execCommand('copy');
            tempInput.remove();
            showCopied();
        }
    });

    // v2.1.2 — #save-api-url button is no longer rendered in the UI (the Backend
    // API URL is an internal implementation detail; merchants shouldn't see or
    // edit it). The click handler is retained as dead code in case we ever want
    // to re-introduce a self-host mode, but under normal operation it never fires.
    $(document).on('click', '#save-api-url', function () {
        var button = $(this);
        var result = $('#register-result');
        var newUrl = ($('#api-url-field').val() || '').replace(/\/+$/, '');
        if (!newUrl) {
            result.css('color', 'var(--cb2-danger)').text('Please enter a valid API URL.');
            return;
        }
        button.prop('disabled', true).html('<span class="spinner is-active" style="float:none;margin:0;"></span> Saving…');
        $.ajax({
            url: cfg.ajaxUrl,
            method: 'POST',
            data: { action: 'convertybot_save_settings', nonce: cfg.adminNonce, api_url: newUrl },
        }).done(function (saveResp) {
            if (!saveResp.success) {
                result.css('color', 'var(--cb2-danger)').text('Failed to save URL: ' + (saveResp.data || 'Unknown error'));
                button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & re-register');
                return;
            }
            result.css('color', 'var(--cb2-brand)').text('URL saved. Re-registering…');
            $.ajax({
                url: cfg.ajaxUrl,
                method: 'POST',
                data: { action: 'convertybot_register_shop', nonce: cfg.adminNonce },
            }).done(function (regResp) {
                if (regResp.success) {
                    result.css('color', 'var(--cb2-success)').text('API URL saved & shop registered.');
                    setTimeout(function () { window.location.reload(); }, 1200);
                } else {
                    result.css('color', 'var(--cb2-warning)').text('URL saved but registration failed: ' + (regResp.data || 'Backend unreachable.'));
                }
                button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & re-register');
            }).fail(function () {
                result.css('color', 'var(--cb2-warning)').text('URL saved but could not reach backend.');
                button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & re-register');
            });
        }).fail(function () {
            result.css('color', 'var(--cb2-danger)').text('Failed to save settings.');
            button.prop('disabled', false).html('<span class="dashicons dashicons-saved"></span> Save & re-register');
        });
    });

    // ======================================================================
    // Bootstrap
    // ======================================================================
    loadAndRender();
});
