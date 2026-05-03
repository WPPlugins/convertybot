/**
 * ConvertyBot onboarding tour — v2.3.0.
 *
 * Self-contained overlay tour (no external library). Guides a new merchant
 * through:
 *   1. Welcome (Subscription page)           — plan + usage at a glance
 *   2. API key                                — what it is, how to copy
 *   3. Plans + packs                          — upgrade path
 *   4. Configuration → Appearance            — colours, position
 *   5. Configuration → Voice & persona        — name, avatar, welcome msg
 *   6. Configuration → Strategies             — plan-capped toggles
 *   7. Coupons                                 — create a rule, watch stats
 *   8. Integrations                            — Klaviyo/webhook/etc.
 *   9. Analytics                               — where the numbers live
 *  10. Done                                    — open store & watch the bot go
 *
 * Steps spanning different admin pages survive navigation via a step cursor
 * persisted in user meta (AJAX). Dismissible via X / Skip / ESC. Resumable
 * via the "Replay setup tour" link in the admin header.
 */
(function () {
    'use strict';

    var cfg = window.convertyBotOnboarding || null;
    if (!cfg) return;

    // ---------- step catalogue --------------------------------------------

    var STEPS = [
        {
            id: 'welcome',
            page: 'subscription',
            target: null, // centered modal
            title: 'Welcome to ConvertyBot 👋',
            body: 'Let\'s set up your AI sales assistant in a couple of minutes. You can skip at any time and restart from the "Replay setup tour" link.',
            primaryLabel: 'Get started →',
        },
        {
            id: 'plan-hero',
            page: 'subscription',
            target: '.cb2-hero, .cb2-plan-hero, [data-hero]',
            title: 'Your plan + usage',
            body: 'At a glance: which plan you\'re on, where your quota sits this cycle, and when it renews. You\'re on Free Trial until you upgrade.',
        },
        {
            id: 'usage',
            page: 'subscription',
            target: '#cb-usage-grid, .cb2-usage, [data-usage]',
            title: 'Conversations + visitors',
            body: 'Each paid plan has a monthly conversation cap. Visitors analysed is unlimited on Free Trial. Need more mid-month? Buy an overage pack below.',
        },
        {
            id: 'packs',
            page: 'subscription',
            target: '#cb-packs-grid, .cb2-packs, [data-packs]',
            title: 'Overage packs',
            body: 'Top up with $5 / $20 / $35 one-time packs. They activate instantly and apply on top of your plan quota.',
        },
        {
            // v2.3.3 — redirected from the Subscription page to the
            // Configuration → Developer tab. The Subscription page no
            // longer has a visible API-key section; the Developer tab
            // now hosts every API-credential surface.
            id: 'api-key',
            page: 'configuration',
            target: '[data-tab="developer"]',
            title: 'API keys & developer tools',
            body: 'Everything a developer needs lives here: your plugin connection key, the public token for external apps, quick-start curl examples, and the endpoint reference. The plugin is already wired — you only come here if you\'re integrating with your own tools.',
            afterClick: function () {
                var btn = document.querySelector('[data-tab="developer"]');
                if (btn) btn.click();
            },
        },
        {
            id: 'config-appearance',
            page: 'configuration',
            target: '[data-tab="appearance"]',
            title: 'Make it yours',
            body: 'Colours, position, avatar, launcher label — everything visible to your customers. Pro+ unlocks full custom branding.',
            afterClick: function () {
                var btn = document.querySelector('[data-tab="appearance"]');
                if (btn) btn.click();
            },
        },
        {
            id: 'config-voice',
            page: 'configuration',
            target: '[data-tab="voice"]',
            title: 'Voice & persona',
            body: 'Give the bot a name (default: Gabriel), pick a personality and response style, and set your greeting + farewell messages. This is what your customers see first.',
            afterClick: function () {
                var btn = document.querySelector('[data-tab="voice"]');
                if (btn) btn.click();
            },
        },
        {
            id: 'config-strategies',
            page: 'configuration',
            target: '[data-tab="strategies"]',
            title: 'Proactive strategies',
            body: 'Seven levels of engagement from Ghost (passive) to Blitz (flash offers). Your plan decides which you can enable — lower tiers are locked with an "Upgrade to X" badge.',
            afterClick: function () {
                var btn = document.querySelector('[data-tab="strategies"]');
                if (btn) btn.click();
            },
        },
        {
            id: 'coupons-intro',
            page: 'coupons',
            target: null,
            title: 'Smart coupons (Starter+)',
            body: 'Coupons are the bot\'s closing tool. Define RULES, and the bot issues a personalised code the moment a visitor matches the trigger — time on page, cart value, exit intent.',
        },
        {
            id: 'coupons-create',
            page: 'coupons',
            target: '.cb-new-coupon-rule, #create-coupon-rule, [data-create-coupon]',
            title: 'Create your first rule',
            body: 'Click here to add a rule. Pick a trigger (e.g. "cart total > $50"), a discount (e.g. "10% off"), a validity window, and optional product filters. The bot does the rest.',
        },
        {
            id: 'coupons-stats',
            page: 'coupons',
            target: '.cb-coupon-stats, [data-coupon-stats], .coupon-analytics',
            title: 'Watch the numbers',
            body: 'Every rule gets its own stats: how many times it fired, how many redemptions, the revenue it unlocked, and the ROI. Losers get pruned, winners scaled.',
        },
        {
            id: 'integrations',
            page: 'integrations',
            target: null,
            title: 'Push events anywhere',
            body: 'Klaviyo + Mailchimp (Pro+), or a webhook to Zapier / n8n / Make / Slack / any URL (Business+). Every conversion event can fire a downstream automation.',
        },
        {
            id: 'analytics',
            page: 'analytics',
            target: null,
            title: 'Your numbers',
            body: 'Conversations, conversions, coupon ROI, visitor journeys — all in one place. CSV + PDF export is available on Pro+.',
        },
        {
            id: 'done',
            page: null, // shown wherever the tour ends
            target: null,
            title: 'You\'re all set 🎉',
            body: 'Visit your storefront and the widget is live. Leave the tab open for a minute — proactive engagement triggers will start firing. Any time you want a recap, click "Replay setup tour" in the header.',
            primaryLabel: 'Finish',
            isFinal: true,
        },
    ];

    // ---------- state helpers ---------------------------------------------

    function saveProgress(step, completed) {
        var body = new URLSearchParams();
        body.append('action', 'convertybot_onboarding_progress');
        body.append('nonce', cfg.nonce);
        body.append('step', String(step));
        if (completed) body.append('completed', '1');

        // v2.3.1 — tour save MUST survive cross-page navigation. The old
        // `fetch(...)` was fire-and-forget: when goToStep() called this and
        // then set `window.location.href` on the next line, the browser
        // cancelled the in-flight request. That left the saved step stuck
        // at the previous value, so landing on the next page saw the wrong
        // state and triggered the "Continue setup" pill — creating the
        // coupons ↔ integrations ping-pong loop the merchant reported.
        //
        // Defence-in-depth:
        //   1. `navigator.sendBeacon` — browser queues the request and
        //      guarantees delivery even mid-unload. Best fit for this case.
        //   2. fetch with `keepalive: true` — same idea, used as fallback
        //      on older Safari where sendBeacon doesn't set credentials.
        var beaconOk = false;
        try {
            if (typeof navigator !== 'undefined' && typeof navigator.sendBeacon === 'function') {
                // sendBeacon serializes URLSearchParams as form-urlencoded.
                beaconOk = navigator.sendBeacon(cfg.ajaxUrl, body);
            }
        } catch (e) { beaconOk = false; }

        if (!beaconOk) {
            try {
                fetch(cfg.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                    body: body.toString(),
                    keepalive: true,
                }).catch(function () {});
            } catch (e) { /* silent */ }
        }
    }

    function dismiss() {
        var body = new URLSearchParams();
        body.append('action', 'convertybot_onboarding_dismiss');
        body.append('nonce', cfg.nonce);
        try {
            fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: body.toString(),
            }).catch(function () {});
        } catch (e) {}
    }

    function restart() {
        var body = new URLSearchParams();
        body.append('action', 'convertybot_onboarding_restart');
        body.append('nonce', cfg.nonce);
        fetch(cfg.ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        }).then(function () { window.location.reload(); });
    }

    // ---------- overlay rendering -----------------------------------------

    var overlayEl, popoverEl;

    function buildOverlay() {
        if (overlayEl) return;
        overlayEl = document.createElement('div');
        overlayEl.className = 'cb-tour-overlay';
        overlayEl.innerHTML =
            '<svg class="cb-tour-mask" aria-hidden="true">' +
                '<defs><mask id="cb-tour-mask-cut">' +
                    '<rect width="100%" height="100%" fill="white"/>' +
                    '<rect id="cb-tour-hole" x="0" y="0" width="0" height="0" rx="8" fill="black"/>' +
                '</mask></defs>' +
                '<rect width="100%" height="100%" fill="rgba(15,23,42,0.55)" mask="url(#cb-tour-mask-cut)"/>' +
            '</svg>';
        document.body.appendChild(overlayEl);

        popoverEl = document.createElement('div');
        popoverEl.className = 'cb-tour-popover';
        popoverEl.setAttribute('role', 'dialog');
        popoverEl.setAttribute('aria-modal', 'true');
        document.body.appendChild(popoverEl);
    }

    function destroyOverlay() {
        if (overlayEl) { overlayEl.remove(); overlayEl = null; }
        if (popoverEl) { popoverEl.remove(); popoverEl = null; }
        currentTargetEl = null;
        document.removeEventListener('keydown', onKeydown, true);
    }

    function positionHole(el) {
        var hole = document.getElementById('cb-tour-hole');
        if (!hole || !el) { if (hole) hole.setAttribute('width', '0'); return null; }
        var r = el.getBoundingClientRect();
        var pad = 8;
        hole.setAttribute('x', String(r.left - pad));
        hole.setAttribute('y', String(r.top - pad));
        hole.setAttribute('width', String(r.width + pad * 2));
        hole.setAttribute('height', String(r.height + pad * 2));
        return r;
    }

    function positionPopover(rect) {
        if (!popoverEl) return;
        var margin = 16;
        var edge   = 20; // min distance from viewport edge
        var vw = window.innerWidth, vh = window.innerHeight;
        var pw = popoverEl.offsetWidth, ph = popoverEl.offsetHeight;
        var top, left;
        if (!rect) {
            // centered modal
            top  = Math.max(edge, (vh - ph) / 2);
            left = Math.max(edge, (vw - pw) / 2);
        } else {
            // Pick whichever side has more room (bottom vs top of the target).
            // Whatever we pick, clamp to the viewport so the popover never
            // overflows — even if that means it covers part of the target.
            var roomBelow = vh - rect.bottom - margin;
            var roomAbove = rect.top - margin;
            if (roomBelow >= ph + edge || roomBelow >= roomAbove) {
                top = rect.bottom + margin;
            } else {
                top = rect.top - margin - ph;
            }
            // Clamp vertically so the popover always fits in the viewport.
            top = Math.max(edge, Math.min(vh - ph - edge, top));

            // Horizontal: center on target, clamp to viewport.
            left = rect.left + rect.width / 2 - pw / 2;
            left = Math.max(edge, Math.min(vw - pw - edge, left));
        }
        popoverEl.style.top  = top + 'px';
        popoverEl.style.left = left + 'px';
    }

    // ---------- step engine ------------------------------------------------

    var currentStepIdx = 0;
    // v2.3.0 — cache the element matched for the current step so resize /
    // re-layout repositions against the same target (the original resize
    // handler re-queried `step.target.split(',')[0]` which may differ from
    // what actually matched — leading to wrong coords on tall pages).
    var currentTargetEl = null;

    function findStepIndexForPage(page) {
        for (var i = 0; i < STEPS.length; i++) {
            if (STEPS[i].page === page) return i;
        }
        return -1;
    }

    function goToStep(idx) {
        if (idx < 0 || idx >= STEPS.length) { finish(); return; }
        currentStepIdx = idx;
        var step = STEPS[idx];
        saveProgress(idx, false);

        // Same page? render in place. Different page? jump there and let the
        // page-load handler resume.
        if (step.page && step.page !== cfg.currentPage) {
            var url = cfg.pages[step.page];
            if (url) { window.location.href = url; return; }
        }

        if (typeof step.afterClick === 'function') {
            try { step.afterClick(); } catch (e) {}
        }

        buildOverlay();
        renderStep(step);
    }

    function renderStep(step) {
        if (!popoverEl) return;
        var stepNum = currentStepIdx + 1;
        var total   = STEPS.length;
        var primary = step.primaryLabel || (step.isFinal ? cfg.strings.finish : cfg.strings.next);

        popoverEl.innerHTML =
            '<div class="cb-tour-popover__head">' +
                '<span class="cb-tour-popover__progress">' +
                    cfg.strings.step_of.replace('%1$s', stepNum).replace('%2$s', total) +
                '</span>' +
                '<button type="button" class="cb-tour-popover__close" aria-label="' + esc(cfg.strings.skip) + '">×</button>' +
            '</div>' +
            '<h3 class="cb-tour-popover__title">' + esc(step.title) + '</h3>' +
            '<p class="cb-tour-popover__body">' + esc(step.body) + '</p>' +
            '<div class="cb-tour-popover__actions">' +
                (currentStepIdx > 0
                    ? '<button type="button" class="cb-tour-popover__btn cb-tour-popover__btn--ghost" data-back>' + esc(cfg.strings.back) + '</button>'
                    : '<button type="button" class="cb-tour-popover__btn cb-tour-popover__btn--ghost" data-skip>' + esc(cfg.strings.skip) + '</button>') +
                '<button type="button" class="cb-tour-popover__btn cb-tour-popover__btn--primary" data-next>' + esc(primary) + '</button>' +
            '</div>';

        // Find + highlight target
        var targetEl = null;
        if (step.target) {
            var selectors = step.target.split(',').map(function (s) { return s.trim(); });
            for (var i = 0; i < selectors.length; i++) {
                targetEl = document.querySelector(selectors[i]);
                if (targetEl) break;
            }
        }

        currentTargetEl = targetEl;

        if (targetEl) {
            // Smooth-scroll then re-measure. The original code used a single
            // 200ms timeout, but the smooth-scroll animation is longer than
            // that on most browsers, so getBoundingClientRect() returned the
            // pre-scroll rect — causing the popover to land off-screen until
            // the next resize event fixed it (hence the "opening DevTools
            // fixes it" symptom). We now reposition a few times as the scroll
            // settles and also on the `scrollend` event where supported.
            targetEl.scrollIntoView({ behavior: 'smooth', block: 'center' });

            var attempts = [50, 250, 500, 800];
            attempts.forEach(function (delay) {
                setTimeout(function () {
                    if (currentTargetEl !== targetEl) return; // step changed
                    positionPopover(positionHole(targetEl));
                }, delay);
            });

            // `scrollend` fires once the smooth scroll truly settles (modern
            // Chrome/Edge; Firefox as of late 2024). Harmless no-op elsewhere.
            var onScrollEnd = function () {
                if (currentTargetEl !== targetEl) return;
                positionPopover(positionHole(targetEl));
                window.removeEventListener('scrollend', onScrollEnd);
            };
            window.addEventListener('scrollend', onScrollEnd, { once: true });
        } else {
            positionHole(null);
            positionPopover(null);
        }

        // Wire buttons
        popoverEl.querySelector('[data-next]').addEventListener('click', function () {
            if (step.isFinal) { finish(); return; }
            goToStep(currentStepIdx + 1);
        });
        var backBtn = popoverEl.querySelector('[data-back]');
        if (backBtn) backBtn.addEventListener('click', function () { goToStep(currentStepIdx - 1); });
        var skipBtn = popoverEl.querySelector('[data-skip]');
        if (skipBtn) skipBtn.addEventListener('click', skip);
        popoverEl.querySelector('.cb-tour-popover__close').addEventListener('click', skip);

        document.addEventListener('keydown', onKeydown, true);
    }

    function onKeydown(ev) {
        if (ev.key === 'Escape') { ev.preventDefault(); skip(); }
        if (ev.key === 'ArrowRight' || ev.key === 'Enter') {
            var step = STEPS[currentStepIdx];
            if (step && step.isFinal) finish();
            else goToStep(currentStepIdx + 1);
        }
        if (ev.key === 'ArrowLeft' && currentStepIdx > 0) goToStep(currentStepIdx - 1);
    }

    function skip() {
        destroyOverlay();
        dismiss();
    }

    function finish() {
        destroyOverlay();
        saveProgress(STEPS.length, true);
    }

    // ---------- entry point ------------------------------------------------

    function maybeStart() {
        var state = cfg.state || {};
        if (state.dismissed || state.completed) return;

        var savedIdx = typeof state.step === 'number' ? state.step : 0;
        if (savedIdx >= STEPS.length) return;

        var step = STEPS[savedIdx];

        // v2.3.1 — if the saved step's page differs from the current page,
        // first check whether the current page belongs to a later step in
        // the tour. This happens when the merchant hits Next and navigates
        // forward but saveProgress lost the race with window.location.href
        // (see comment in saveProgress). Previously this triggered the
        // "Continue setup" pill, which pulled them back to the prior page —
        // creating an infinite ping-pong when they pressed Next again.
        // Fast-forwarding to the step that matches the current page breaks
        // the loop and is what the merchant actually wanted.
        if (step.page && step.page !== cfg.currentPage && cfg.currentPage !== 'unknown') {
            var forwardIdx = findLaterStepForPage(cfg.currentPage, savedIdx);
            if (forwardIdx !== -1) {
                // Resume from the forward step. saveProgress on goToStep will
                // update the server so future page loads are in sync.
                setTimeout(function () { goToStep(forwardIdx); }, 400);
                return;
            }
            // Otherwise the merchant genuinely navigated somewhere unrelated
            // — show the pill so they can resume at their real step.
            showContinuePill(savedIdx);
            return;
        }

        // Small delay so the admin page has time to render.
        setTimeout(function () { goToStep(savedIdx); }, 400);
    }

    // v2.3.1 — find the first step AFTER `fromIdx` whose `page` equals
    // `currentPage`. Used by the fast-forward rescue in maybeStart.
    function findLaterStepForPage(currentPage, fromIdx) {
        for (var i = fromIdx + 1; i < STEPS.length; i++) {
            if (STEPS[i].page === currentPage) return i;
        }
        return -1;
    }

    function showContinuePill(idx) {
        var pill = document.createElement('button');
        pill.type = 'button';
        pill.className = 'cb-tour-resume-pill';
        pill.innerHTML = '<span class="dashicons dashicons-sos"></span> ' + esc(cfg.strings.continue);
        pill.addEventListener('click', function () { goToStep(idx); });
        document.body.appendChild(pill);
    }

    // Wire the "Replay setup tour" link (placed by the admin header if present).
    document.addEventListener('click', function (ev) {
        var el = ev.target.closest('[data-cb-tour-restart]');
        if (!el) return;
        ev.preventDefault();
        restart();
    });

    // Utility
    function esc(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // Reposition on resize / scroll while the popover is open. Reuses the
    // cached target so we don't re-query the DOM (and don't accidentally
    // pick a different selector variant than what originally matched).
    function reposition() {
        if (!popoverEl) return;
        var rect = currentTargetEl ? positionHole(currentTargetEl) : null;
        positionPopover(rect);
    }
    window.addEventListener('resize', reposition);
    window.addEventListener('scroll', reposition, { passive: true });

    // Boot after DOM ready.
    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', maybeStart);
    } else {
        maybeStart();
    }
})();
