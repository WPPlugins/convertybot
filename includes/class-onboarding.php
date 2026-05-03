<?php
/**
 * ConvertyBot — Onboarding tour controller (v2.3.0).
 *
 * Guides a new merchant admin through the plugin interfaces on first visit:
 * Subscription → Configuration (appearance / voice / strategies) →
 * Integrations → Products sync. Survives cross-page navigation by persisting
 * the current step in user meta. Dismissible at any point.
 *
 * Front-end implementation is a self-contained overlay tour in
 * `assets/js/admin-onboarding.js` — no external library, no CDN, no jQuery.
 */

if (!defined('ABSPATH')) exit;

class ConvertyBot_Onboarding {

    const USER_META_KEY = 'convertybot_onboarding_state';
    const NONCE_ACTION  = 'convertybot_onboarding';

    private static $instance = null;

    public static function instance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    private function __construct() {
        // Seed the tour flag on plugin activation (handled from convertybot.php).
        // Here we just wire up the WP hooks.
        add_action('admin_enqueue_scripts', array($this, 'enqueue_assets'));
        add_action('wp_ajax_convertybot_onboarding_progress', array($this, 'ajax_save_progress'));
        add_action('wp_ajax_convertybot_onboarding_dismiss',  array($this, 'ajax_dismiss'));
        add_action('wp_ajax_convertybot_onboarding_restart',  array($this, 'ajax_restart'));
    }

    /**
     * Called from the plugin's activation hook. Resets the tour flag for the
     * current (typically the admin doing the install) so the tour kicks in on
     * their next visit to any ConvertyBot admin page.
     */
    public static function mark_fresh_install() {
        $user_id = get_current_user_id();
        if ($user_id) {
            update_user_meta($user_id, self::USER_META_KEY, array(
                'step'        => 0,
                'dismissed'   => false,
                'completed'   => false,
                'started_at'  => time(),
            ));
        }
    }

    /**
     * Enqueue tour assets only on ConvertyBot admin pages — keeps the rest of
     * wp-admin clean. Passes current state + localized strings to JS.
     */
    public function enqueue_assets($hook) {
        if (!$this->is_convertybot_screen($hook)) return;

        $user_id = get_current_user_id();
        $state   = $user_id ? get_user_meta($user_id, self::USER_META_KEY, true) : array();
        if (!is_array($state)) $state = array();

        // If the tour has been explicitly dismissed or completed, don't run —
        // admin can restart it via the "Replay setup tour" link.
        $state = array_merge(array(
            'step'      => 0,
            'dismissed' => false,
            'completed' => false,
        ), $state);

        wp_enqueue_style(
            'convertybot-onboarding',
            CONVERTYBOT_PLUGIN_URL . 'assets/css/admin-onboarding.css',
            array(),
            CONVERTYBOT_VERSION
        );

        wp_enqueue_script(
            'convertybot-onboarding',
            CONVERTYBOT_PLUGIN_URL . 'assets/js/admin-onboarding.js',
            array(),
            CONVERTYBOT_VERSION,
            true
        );

        wp_localize_script('convertybot-onboarding', 'convertyBotOnboarding', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce(self::NONCE_ACTION),
            'state'   => $state,
            'pages'   => array(
                // Map admin-page slugs to the URLs the tour navigates between.
                // NOTE: the Configuration page's real WP slug is `convertybot-config`
                // (see class-admin.php::add_admin_menu). Pointing to
                // `convertybot-configuration` 404s inside wp-admin.
                'subscription'  => admin_url('admin.php?page=convertybot-subscription'),
                'configuration' => admin_url('admin.php?page=convertybot-config'),
                'integrations'  => admin_url('admin.php?page=convertybot-integrations'),
                'analytics'     => admin_url('admin.php?page=convertybot-analytics'),
                'coupons'       => admin_url('admin.php?page=convertybot-coupons'),
                'dashboard'     => admin_url('admin.php?page=convertybot'),
            ),
            'currentPage' => $this->screen_slug($hook),
            'strings' => array(
                'next'      => __('Next', 'convertybot'),
                'back'      => __('Back', 'convertybot'),
                'skip'      => __('Skip tour', 'convertybot'),
                'finish'    => __('All done!', 'convertybot'),
                'replay'    => __('Replay setup tour', 'convertybot'),
                'step_of'   => __('Step %1$s of %2$s', 'convertybot'),
                'continue'  => __('Continue setup →', 'convertybot'),
                'resuming'  => __('Resuming your setup tour.', 'convertybot'),
            ),
        ));
    }

    /**
     * True only for ConvertyBot admin screens — uses the hook suffix WP gives
     * `admin_enqueue_scripts` to distinguish our pages from everyone else's.
     */
    private function is_convertybot_screen($hook) {
        if (!is_string($hook)) return false;
        return (strpos($hook, 'convertybot') !== false) ||
               (strpos($hook, 'toplevel_page_convertybot') !== false);
    }

    /**
     * Translate the WP hook suffix into a short page slug the JS understands.
     * e.g. "convertybot_page_convertybot-configuration" → "configuration".
     */
    private function screen_slug($hook) {
        // Check the most-specific slugs first — a naive substring test for
        // `convertybot-config` would also match `convertybot-configuration`
        // (legacy) or any future slug with that prefix. Order matters.
        if (strpos($hook, 'convertybot-subscription')  !== false) return 'subscription';
        if (strpos($hook, 'convertybot-integrations')  !== false) return 'integrations';
        if (strpos($hook, 'convertybot-analytics')     !== false) return 'analytics';
        if (strpos($hook, 'convertybot-coupons')       !== false) return 'coupons';
        if (strpos($hook, 'convertybot-conversations') !== false) return 'conversations';
        if (strpos($hook, 'convertybot-visitor-journeys') !== false) return 'visitor-journeys';
        if (strpos($hook, 'convertybot-setup')         !== false) return 'setup';
        // Real slug is `convertybot-config`; accept the legacy `-configuration`
        // variant too in case any stale bookmark or link uses it.
        if (strpos($hook, 'convertybot-config')        !== false) return 'configuration';
        if (strpos($hook, 'toplevel_page_convertybot') !== false) return 'dashboard';
        return 'unknown';
    }

    /** AJAX — persist the current step as the merchant progresses through. */
    public function ajax_save_progress() {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }
        $step      = isset($_POST['step']) ? max(0, intval($_POST['step'])) : 0;
        $completed = !empty($_POST['completed']);
        $user_id   = get_current_user_id();
        $existing  = get_user_meta($user_id, self::USER_META_KEY, true);
        if (!is_array($existing)) $existing = array();
        $existing['step']      = $step;
        $existing['completed'] = (bool) $completed;
        $existing['updated_at'] = time();
        update_user_meta($user_id, self::USER_META_KEY, $existing);
        wp_send_json_success(array('ok' => true));
    }

    /** AJAX — merchant hit "Skip tour". */
    public function ajax_dismiss() {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }
        $user_id  = get_current_user_id();
        $existing = get_user_meta($user_id, self::USER_META_KEY, true);
        if (!is_array($existing)) $existing = array();
        $existing['dismissed']    = true;
        $existing['dismissed_at'] = time();
        update_user_meta($user_id, self::USER_META_KEY, $existing);
        wp_send_json_success(array('ok' => true));
    }

    /** AJAX — "Replay setup tour" link resets everything. */
    public function ajax_restart() {
        check_ajax_referer(self::NONCE_ACTION, 'nonce');
        if (!current_user_can('manage_options')) {
            wp_send_json_error(array('error' => 'Permission denied'), 403);
            return;
        }
        $user_id = get_current_user_id();
        update_user_meta($user_id, self::USER_META_KEY, array(
            'step'        => 0,
            'dismissed'   => false,
            'completed'   => false,
            'started_at'  => time(),
        ));
        wp_send_json_success(array('ok' => true));
    }
}
