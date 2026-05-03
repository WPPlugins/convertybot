/**
 * ConvertyBot — Admin Configuration page (V2.1.1)
 *
 * Adds:
 *   - Tab switching (role="tablist", aria-selected, arrow-key nav, hash sync)
 *   - Sticky "unsaved changes" save bar (shows when form is dirty)
 *   - Live preview wiring (kept from previous version)
 *   - Strategy-card visual sync + engagement_level mirror (was inline in PHP)
 *   - Plan-aware field gating (server seeds via data-attrs; live refresh via /api/merchant/plan)
 *
 * The actual form-submit AJAX is owned by admin.js (saveConfigurationSettings()).
 * We DO NOT touch that handler — we only show a "saving…" hint and reset the
 * dirty-state once the legacy handler finishes (detected via inline #config-result).
 */
(function ($) {
    'use strict';

    var CONFIG = (typeof window.convertyBotConfig !== 'undefined') ? window.convertyBotConfig : {
        tabs: ['appearance', 'voice', 'strategies', 'behavior', 'advanced'],
        planFeatures: [],
        strings: {}
    };

    var $page = null;
    var $form = null;
    var $tabs = null;
    var $panels = null;
    var $savebar = null;
    var dirty = false;
    var initialSnapshot = '';

    // ---------------------------------------------------------------------
    // Tabs
    // ---------------------------------------------------------------------
    function activateTab(slug, options) {
        options = options || {};
        if (!slug || CONFIG.tabs.indexOf(slug) === -1) {
            slug = CONFIG.tabs[0];
        }

        $tabs.each(function () {
            var $t = $(this);
            var isMatch = $t.attr('data-tab') === slug;
            $t.toggleClass('is-active', isMatch);
            $t.attr('aria-selected', isMatch ? 'true' : 'false');
            $t.attr('tabindex', isMatch ? '0' : '-1');
        });

        $panels.each(function () {
            var $p = $(this);
            var isMatch = $p.attr('data-panel') === slug;
            $p.toggleClass('is-active', isMatch);
            if (isMatch) {
                $p.removeAttr('hidden');
            } else {
                $p.attr('hidden', 'hidden');
            }
        });

        if (options.updateHash !== false) {
            // Use replaceState so each tab change is not a fresh history entry
            try {
                history.replaceState(null, '', '#tab-' + slug);
            } catch (e) {
                window.location.hash = 'tab-' + slug;
            }
        }

        if (options.focus) {
            var $active = $tabs.filter('.is-active');
            if ($active.length) $active[0].focus();
        }
    }

    function bindTabs() {
        $tabs.on('click', function (e) {
            e.preventDefault();
            activateTab($(this).attr('data-tab'));
        });

        // Keyboard: Left/Right/Home/End cycle through the tablist
        $tabs.on('keydown', function (e) {
            var key = e.key;
            var index = $tabs.index(this);
            var total = $tabs.length;
            var nextIndex = null;

            if (key === 'ArrowRight' || key === 'ArrowDown') {
                nextIndex = (index + 1) % total;
            } else if (key === 'ArrowLeft' || key === 'ArrowUp') {
                nextIndex = (index - 1 + total) % total;
            } else if (key === 'Home') {
                nextIndex = 0;
            } else if (key === 'End') {
                nextIndex = total - 1;
            } else {
                return;
            }
            e.preventDefault();
            var slug = $tabs.eq(nextIndex).attr('data-tab');
            activateTab(slug, { focus: true });
        });
    }

    function readHashTab() {
        var h = (window.location.hash || '').replace(/^#/, '');
        if (h.indexOf('tab-') === 0) {
            return h.substring(4);
        }
        return null;
    }

    // ---------------------------------------------------------------------
    // Live preview (color + text)
    // ---------------------------------------------------------------------
    function updatePreviewColors() {
        var primary = $('#secondary_color').val() || '#667eea';
        var accent  = $('#accent_color').val() || '#764ba2';
        var bg      = $('#background_color').val() || '#ffffff';

        document.documentElement.style.setProperty('--preview-primary', primary);
        document.documentElement.style.setProperty('--preview-accent', accent);

        var gradient = 'linear-gradient(135deg, ' + primary + ' 0%, ' + accent + ' 100%)';
        $('.cb2-config-page .chatbot-preview .chat-button, .cb2-config-page .chatbot-preview .chatbot-header')
            .css('background', gradient);
        $('.cb2-config-page .chatbot-preview .chatbot-widget-preview, .cb2-config-page .chatbot-preview .chatbot-body, .cb2-config-page .chatbot-preview .chatbot-footer')
            .css('background-color', bg);
    }

    function bindPreview() {
        $('#secondary_color, #accent_color, #background_color').on('change input', updatePreviewColors);
        $('#header_text').on('input', function () {
            $('.cb2-config-page .chatbot-preview .header-text, .cb2-config-page .chatbot-preview .message-text').text($(this).val());
        });
        $('#button_text').on('input', function () {
            $('.cb2-config-page .chatbot-preview .chat-button').text($(this).val());
        });
        updatePreviewColors();
    }

    // ---------------------------------------------------------------------
    // Strategy cards: visual + engagement_level mirror
    // (was inline <script> in old configuration.php — moved here)
    // ---------------------------------------------------------------------
    function bindStrategyCards() {
        // v2.1.2 — canonical strategy→legacy-integer mapping (keep in sync with
        // server-side plans.ts). Used only to populate the hidden
        // `engagement_level` / `engagement_level_fallback` fields for older
        // backends; the Proactive Strategies tab is the source of truth.
        var priority = ['blitz', 'closer', 'hunter', 'advisor', 'guide', 'host', 'ghost'];
        var strategyToLevel = { ghost: 1, host: 2, guide: 3, advisor: 4, hunter: 5, closer: 6, blitz: 7 };
        var strategyLabels  = { ghost: 'Ghost', host: 'Host', guide: 'Guide', advisor: 'Advisor', hunter: 'Hunter', closer: 'Closer', blitz: 'Blitz' };

        function syncLevel() {
            var checked = $('.cb-strategy-toggle:checked').map(function () { return this.value; }).get();
            var level = 1;
            var strategyName = 'Ghost';
            for (var i = 0; i < priority.length; i++) {
                if (checked.indexOf(priority[i]) !== -1) {
                    level = strategyToLevel[priority[i]] || 4;
                    strategyName = strategyLabels[priority[i]] || 'Ghost';
                    break;
                }
            }
            // Mirror to both hidden inputs (legacy name + v2.1.2 hidden).
            $('#engagement_level').val(level);
            $('#engagement_level_fallback').val(level);
            // Update the read-only display in the Advanced tab.
            var $display = $('#engagement_level_display');
            if ($display.length) {
                $display.html(
                    '<strong>' + level + '</strong> — ' + strategyName +
                    ' <span class="cb2-field__readonly-badge">auto-synced</span>'
                );
            }
        }

        // v2.3.3 — single-strategy selection. The legacy shape accepts
        // `enabled_strategies[]` as an array so the backend contract stays
        // stable (engine already uses the highest-priority strategy from
        // the list), but the UI enforces radio-button behaviour: checking
        // one card unchecks every other. Merchants were confused by being
        // able to tick Ghost + Host + Advisor at once and expected only
        // the "active" mode to be shown as selected.
        $('.cb-strategy-toggle').on('change', function () {
            var $card = $(this).closest('.cb-strategy-card');
            if (this.checked) {
                // Uncheck every other strategy toggle, then mark this card active.
                $('.cb-strategy-toggle').not(this).each(function () {
                    if (this.checked) {
                        this.checked = false;
                        $(this).closest('.cb-strategy-card').removeClass('is-active');
                    }
                });
                $card.addClass('is-active');
            } else {
                // Uncheck = fall back to Ghost (the reactive "always on" mode).
                // Ghost is always allowed on every plan, so this can never
                // leave the shop without a strategy.
                var $ghost = $('.cb-strategy-toggle[value="ghost"]');
                if ($ghost.length && !$ghost.prop('disabled')) {
                    $ghost.prop('checked', true);
                    $ghost.closest('.cb-strategy-card').addClass('is-active');
                }
                $card.removeClass('is-active');
            }
            syncLevel();
        });

        syncLevel();
    }

    // Cross-tab "jump to Proactive strategies" helper used from the Advanced hint.
    $(document).on('click', '[data-switch-tab]', function (ev) {
        ev.preventDefault();
        var target = $(this).data('switch-tab');
        var $tab = $('.cb2-tabs__tab[data-tab="' + target + '"]');
        if ($tab.length) $tab.trigger('click');
    });

    // ---------------------------------------------------------------------
    // Dirty-state tracking + sticky save bar
    // ---------------------------------------------------------------------
    function snapshotForm() {
        if (!$form || !$form.length) return '';
        return $form.serialize();
    }

    function setDirty(isDirty) {
        if (dirty === isDirty) return;
        dirty = isDirty;
        if (!$savebar || !$savebar.length) return;
        $savebar.toggleClass('is-visible', dirty);
        $savebar.attr('aria-hidden', dirty ? 'false' : 'true');
    }

    function checkDirty() {
        var current = snapshotForm();
        setDirty(current !== initialSnapshot);
    }

    // v2.3.3 — suppressed during form submit so beforeunload doesn't show the
    // browser's "Leave site?" prompt when the admin is actually *saving*.
    var isSubmitting = false;

    function bindDirtyTracking() {
        // Any field change in the form flips dirty
        $form.on('input change', ':input', function () {
            checkDirty();
        });

        // v2.3.3 — AJAX-save the form ourselves. The legacy admin.js handler
        // is gated on `$('.convertybot-config').length`, but the v2 config
        // wrap uses `cb2-config-page` instead → that binding never ran, and
        // clicking Save fell through to a native form POST → page navigation
        // → beforeunload fired the "Leave site?" dialog with `dirty=true`.
        // Intercepting here guarantees the save is always AJAX + the dirty
        // state is cleared atomically on success.
        $form.on('submit', function (e) {
            e.preventDefault();
            submitConfigForm();
        });

        // Discard button: reload the page (server values are source of truth)
        $('#cb-savebar-discard').on('click', function () {
            if (!CONFIG.strings.discardConfirm || window.confirm(CONFIG.strings.discardConfirm)) {
                isSubmitting = true;   // suppress beforeunload for the reload
                window.location.reload();
            }
        });

        // After the AJAX save completes, the legacy admin.js writes a notice
        // into #config-result. Watch for that as a belt-and-suspenders signal
        // (even if admin.js's binding wasn't attached, the old observer path
        // stays compatible with any legacy flow).
        var $result = $('#config-result');
        if ($result.length && 'MutationObserver' in window) {
            var mo = new MutationObserver(function () {
                if ($result.find('.notice-success').length) {
                    initialSnapshot = snapshotForm();
                    setDirty(false);
                }
            });
            mo.observe($result[0], { childList: true, subtree: true });
        }

        // Warn on page unload only when the user is actually leaving —
        // not during a save-in-flight, which navigates (in rare fallback
        // paths) only because we asked it to.
        window.addEventListener('beforeunload', function (e) {
            if (dirty && !isSubmitting) {
                e.preventDefault();
                e.returnValue = '';
                return '';
            }
        });
    }

    // v2.3.3 — AJAX save. Mirrors the shape admin.js::saveConfigurationSettings
    // used to POST (action=convertybot_save_settings with the nonce), but lives
    // here so the config page is self-contained and no longer depends on the
    // legacy selector guard.
    function submitConfigForm() {
        isSubmitting = true;

        var $submits = $form.find('input[type="submit"], button[type="submit"]');
        var origLabels = $submits.map(function () { return this.value || this.textContent; }).get();
        $submits.prop('disabled', true).each(function () {
            if ('value' in this && this.tagName === 'INPUT') this.value = CONFIG.strings.saving || 'Saving…';
            else this.textContent = CONFIG.strings.saving || 'Saving…';
        });

        var nonce = (window.convertyBotAdmin && window.convertyBotAdmin.nonce) || '';
        var ajaxUrl = (window.ajaxurl || '/wp-admin/admin-ajax.php');

        $.ajax({
            url: ajaxUrl,
            type: 'POST',
            data: $form.serialize() + '&action=convertybot_save_settings&nonce=' + encodeURIComponent(nonce),
        }).done(function (resp) {
            var $result = $('#config-result');
            if (resp && resp.success) {
                var msg = (resp.data && (resp.data.message || resp.data)) ||
                          (CONFIG.strings.saved || 'Settings saved.');
                if (typeof msg !== 'string') msg = CONFIG.strings.saved || 'Settings saved.';
                $result.html('<div class="notice notice-success is-dismissible"><p>' + msg + '</p></div>');
                initialSnapshot = snapshotForm();
                setDirty(false);
            } else {
                var err = (resp && resp.data) ? resp.data : (CONFIG.strings.saveError || 'Failed to save.');
                if (typeof err !== 'string') err = CONFIG.strings.saveError || 'Failed to save.';
                $result.html('<div class="notice notice-error is-dismissible"><p>' + err + '</p></div>');
            }
        }).fail(function () {
            $('#config-result').html('<div class="notice notice-error is-dismissible"><p>' +
                (CONFIG.strings.saveError || 'Failed to save.') + '</p></div>');
        }).always(function () {
            isSubmitting = false;
            $submits.prop('disabled', false).each(function (i) {
                if ('value' in this && this.tagName === 'INPUT') this.value = origLabels[i];
                else this.textContent = origLabels[i];
            });
        });
    }

    // ---------------------------------------------------------------------
    // Plan-aware field gating
    // ---------------------------------------------------------------------
    function applyPlanFeatures(features) {
        if (!Array.isArray(features)) return;

        // Map data-requires => locked? based on whether the feature is in the list.
        $page.find('.cb2-field--gated').each(function () {
            var $field = $(this);
            var requires = $field.attr('data-requires');
            if (!requires) return;
            var hasFeature = features.indexOf(requires) !== -1;
            $field.toggleClass('is-locked', !hasFeature);
            $field.find('input, select, textarea, button').each(function () {
                // Don't re-enable Discard / unrelated buttons — they aren't inside .cb2-field--gated.
                this.disabled = !hasFeature;
            });

            // Toggle lock badge visibility (if present)
            var $badge = $field.find('.cb2-lock-badge');
            $badge.toggle(!hasFeature);
        });

        // Also update the page data-attrs for any other JS that may read them
        $page.attr('data-feature-custom-branding',  features.indexOf('custom_branding') !== -1 ? '1' : '0');
        $page.attr('data-feature-branding-removal', features.indexOf('convertybot_branding_removal') !== -1 ? '1' : '0');
        $page.attr('data-feature-white-label',      features.indexOf('white_label') !== -1 ? '1' : '0');
        $page.attr('data-feature-api-access',       features.indexOf('api_access') !== -1 ? '1' : '0');
    }

    // v2.3.1 — unlock proactive-strategy cards based on the authoritative
    // plan catalogue. Previously the cards were rendered server-side from the
    // stale WP option `subscription_tier` (set at install, never updated on
    // plan changes), so a Business subscriber saw every Upsell card locked.
    // This runs when /merchant/plan returns with the live `allowedStrategies`.
    //
    // v2.3.3 — also honours the `isActive` flag. When the subscription is
    // expired/cancelled past grace, every strategy card is hard-locked
    // regardless of plan tier, and the save button is disabled. Matches the
    // backend's `requireActiveSubscription()` guard on /merchant/strategies.
    function applyAllowedStrategies(allowedStrategies, planSlug, isActive) {
        if (!Array.isArray(allowedStrategies)) allowedStrategies = [];
        var $grid = $page.find('.cb-strategy-grid');
        if (!$grid.length) return;

        // Inactive sub → lock EVERYTHING and short-circuit.
        var forceLockAll = (isActive === false);

        $grid.find('.cb-strategy-card').each(function () {
            var $card = $(this);
            var slug  = $card.attr('data-strategy') || $card.find('.cb-strategy-toggle').val();
            if (!slug) return;

            var isAllowed = !forceLockAll && allowedStrategies.indexOf(slug) !== -1;
            $card.toggleClass('cb-strategy-card--locked', !isAllowed);
            var $toggle = $card.find('.cb-strategy-toggle');
            $toggle.prop('disabled', !isAllowed);

            var $lock = $card.find('.cb-strategy-card__lock');
            if ($lock.length) {
                if (isAllowed) {
                    $lock.hide();
                } else {
                    if (forceLockAll) {
                        $lock.html('<span class="dashicons dashicons-warning"></span> ' +
                            'Subscription inactive');
                    }
                    $lock.show();
                }
            }
        });

        // Disable the main Save button for the strategies panel when sub
        // is inactive so the merchant sees the lock is global, not per-card.
        if (forceLockAll) {
            $page.find('#cb-panel-strategies input[type="submit"], ' +
                       '#cb-panel-strategies button[type="submit"]').prop('disabled', true);
        }

        if (planSlug) {
            var pretty = String(planSlug).replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
            $page.find('.cb2-field__hint strong').each(function () {
                var $el = $(this);
                if ($el.closest('.cb2-field__hint').text().toLowerCase().indexOf('current plan') !== -1) {
                    $el.text(pretty);
                }
            });
        }
    }

    function refreshPlanFromBackend() {
        // The configuration page does not get the API key/URL passed in directly
        // (that lives on the subscription page). So we use admin-ajax with a
        // proxy action. If the action is not registered, we just keep the
        // server-seeded values. This keeps us off the backend API contract.
        if (!window.convertyBotAdmin || !window.convertyBotAdmin.nonce) {
            return; // No nonce available — skip
        }

        $.ajax({
            url: (window.ajaxurl || '/wp-admin/admin-ajax.php'),
            type: 'POST',
            data: {
                action: 'convertybot_get_plan_features',
                nonce: window.convertyBotAdmin.nonce
            },
            timeout: 8000
        }).done(function (resp) {
            if (resp && resp.success && resp.data && Array.isArray(resp.data.features)) {
                applyPlanFeatures(resp.data.features);
                // v2.3.1 — unlock strategy cards based on the live plan.
                // v2.3.3 — also pass isActive so an inactive subscription
                // hard-locks every strategy (parallels backend guard).
                applyAllowedStrategies(
                    resp.data.allowedStrategies || [],
                    resp.data.plan,
                    resp.data.isActive !== false
                );
                if (resp.data.plan && $('.cb2-config-plan-label').length) {
                    var pretty = String(resp.data.plan).replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
                    $('.cb2-config-plan-label').text(pretty);
                }
            }
        }).fail(function () {
            // Silent fallback: keep server-seeded gating.
        });
    }

    // ---------------------------------------------------------------------
    // v2.3.3 — bindSaveLabelSwap REMOVED.
    //
    // It used to do a label swap on form submit, with a 6-second timeout to
    // restore. After we added submitConfigForm() (the proper AJAX save), both
    // handlers fired on every submit:
    //   1. submitConfigForm captures the original label and switches to "Saving…".
    //   2. bindSaveLabelSwap THEN reads `this.value` — but value is already
    //      "Saving…" (from step 1) — and stores THAT as `_origLabel`.
    //   3. submitConfigForm's .always() restores correctly to "Save changes".
    //   4. 6s later, bindSaveLabelSwap's setTimeout fires, restores from
    //      `_origLabel` = "Saving…" → button is stuck on "Saving…" forever.
    //
    // The user observed this as: change a setting, switch tab → both Save
    // buttons (savebar + bottom) read "Saving…" without anyone having clicked
    // them. The previous save's stale 6s timer had run and corrupted the labels.
    //
    // submitConfigForm handles the label swap correctly on its own (proper
    // capture-before-change semantics + always-restore on AJAX completion).
    function bindSaveLabelSwap() { /* intentionally empty — kept for call-site compatibility */ }

    // ---------------------------------------------------------------------
    // Boot
    // ---------------------------------------------------------------------
    $(function () {
        $page = $('#convertybot-configuration');
        if (!$page.length) return;

        $form = $('#config-form');
        $tabs = $page.find('.cb2-tab');
        $panels = $page.find('.cb2-panel');
        $savebar = $('#cb-savebar');

        // Pick initial tab from URL hash, else first tab.
        var initial = readHashTab();
        if (!initial && CONFIG.tabs && CONFIG.tabs.length) initial = CONFIG.tabs[0];
        activateTab(initial, { updateHash: false });

        // React to hash changes (e.g. user pastes a deep link)
        window.addEventListener('hashchange', function () {
            var t = readHashTab();
            if (t) activateTab(t, { updateHash: false });
        });

        bindTabs();
        bindPreview();
        bindStrategyCards();

        initialSnapshot = snapshotForm();
        bindDirtyTracking();
        bindSaveLabelSwap();

        // Plan gating: apply server-seeded list immediately, then try to refresh.
        if (CONFIG.planFeatures) {
            applyPlanFeatures(CONFIG.planFeatures);
        }
        refreshPlanFromBackend();
    });
})(jQuery);
