<?php
/**
 * Integrations admin page (v2.2.0, redesigned in 2.3.1 to match the cb2 design
 * language used by Subscription / Configuration).
 *
 * Lists every external provider (Klaviyo, Mailchimp, Zapier, Slack, …) with a
 * connect / disconnect button. Klaviyo + Mailchimp talk to the real provider
 * APIs; the rest are still scaffolding stubs and render as "Coming soon".
 *
 * The merchant's plan is enforced server-side in `routes/integrations.ts`. We
 * surface that here as a locked badge ("Upgrade to Pro") on Free/Starter/Growth.
 */

if (!defined('ABSPATH')) exit;

$nonce = wp_create_nonce('convertybot_subscription_nonce');
$ajax_url = admin_url('admin-ajax.php');

/**
 * Provider catalogue rendered on this page.
 *
 * `credentials_kind` drives which form the JS renders:
 *   - 'apikey'      → single password-masked field (Klaviyo, Mailchimp)
 *   - 'webhook_url' → URL field + optional HMAC secret (custom_webhook, zapier, n8n, make, slack)
 *   - 'oauth'       → "Coming soon" placeholder (meta_ads, google_analytics)
 */
$providers = array(
    'klaviyo' => array(
        'label'           => __('Klaviyo', 'convertybot'),
        'description'     => __('Sync contacts and chat events to Klaviyo flows and segments.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'apikey',
        'hint'            => __('Your Klaviyo Private API Key (starts with pk_).', 'convertybot'),
        'placeholder'     => 'pk_xxxxxxxxxxxxxxxxxxxxxxxx',
        'icon'            => 'email-alt',
    ),
    'mailchimp' => array(
        'label'           => __('Mailchimp', 'convertybot'),
        'description'     => __('Subscribe visitors to an audience and attribute orders.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'apikey',
        'hint'            => __('Your Mailchimp API key (ends with -us21 or similar).', 'convertybot'),
        'placeholder'     => 'xxxxxxxxxxxx-us21',
        'icon'            => 'email',
    ),
    'custom_webhook' => array(
        'label'           => __('Custom Webhook', 'convertybot'),
        'description'     => __('POST every ConvertyBot event to any HTTPS URL you control.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'webhook_url',
        'hint'            => __('Paste the endpoint URL. Add an HMAC secret to verify payload authenticity.', 'convertybot'),
        'placeholder'     => 'https://hooks.example.com/convertybot',
        'icon'            => 'rest-api',
    ),
    'zapier' => array(
        'label'           => __('Zapier', 'convertybot'),
        'description'     => __('Trigger a Zap on every ConvertyBot event.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'webhook_url',
        'hint'            => __('In Zapier, create a "Webhooks by Zapier — Catch Hook" trigger and paste its Webhook URL here.', 'convertybot'),
        'placeholder'     => 'https://hooks.zapier.com/hooks/catch/...',
        'icon'            => 'share-alt2',
    ),
    'n8n' => array(
        'label'           => __('n8n', 'convertybot'),
        'description'     => __('Send events to an n8n Webhook node and orchestrate downstream automations.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'webhook_url',
        'hint'            => __('Add a Webhook node in n8n and paste its URL here.', 'convertybot'),
        'placeholder'     => 'https://n8n.example.com/webhook/...',
        'icon'            => 'networking',
    ),
    'make' => array(
        'label'           => __('Make.com', 'convertybot'),
        'description'     => __('Trigger a Make scenario from any ConvertyBot event.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'webhook_url',
        'hint'            => __('Create a Custom Webhooks trigger in Make and paste its URL here.', 'convertybot'),
        'placeholder'     => 'https://hook.make.com/...',
        'icon'            => 'admin-generic',
    ),
    'slack' => array(
        'label'           => __('Slack', 'convertybot'),
        'description'     => __('Post conversion alerts and live conversation summaries to a Slack channel.', 'convertybot'),
        'implemented'     => true,
        'credentials_kind'=> 'webhook_url',
        'hint'            => __('Use a Slack Incoming Webhook URL (workspace settings → Apps → Incoming Webhooks).', 'convertybot'),
        'placeholder'     => 'https://hooks.slack.com/services/...',
        'icon'            => 'format-chat',
    ),
    'meta_ads' => array(
        'label'           => __('Meta Ads (Facebook)', 'convertybot'),
        'description'     => __('Conversions API. Coming soon.', 'convertybot'),
        'implemented'     => false,
        'credentials_kind'=> 'oauth',
        'icon'            => 'facebook-alt',
    ),
    'google_analytics' => array(
        'label'           => __('Google Analytics 4', 'convertybot'),
        'description'     => __('Measurement Protocol events. Coming soon.', 'convertybot'),
        'implemented'     => false,
        'credentials_kind'=> 'oauth',
        'icon'            => 'chart-area',
    ),
);
?>
<div class="wrap cb2-page cb2-integrations">
    <!-- Hero header mirroring the subscription page cb2-hero pattern. -->
    <section class="cb2-hero cb2-hero--integrations" aria-labelledby="cb-int-title">
        <div class="cb2-hero__grid">
            <div>
                <div class="cb2-hero__eyebrow">
                    <span class="dashicons dashicons-share"></span>
                    <?php esc_html_e('Integrations', 'convertybot'); ?>
                </div>
                <h1 class="cb2-hero__plan-name" id="cb-int-title">
                    <?php esc_html_e('Push ConvertyBot events anywhere', 'convertybot'); ?>
                </h1>
                <p class="cb2-hero__subtitle">
                    <?php esc_html_e('Every conversion, coupon, and conversation can trigger downstream flows — Klaviyo, Mailchimp, Zapier, n8n, Make, Slack, or any HTTPS endpoint.', 'convertybot'); ?>
                </p>
            </div>
        </div>
    </section>

    <div id="convertybot-integrations-banner"></div>

    <section class="cb2-section">
        <header class="cb2-section__head">
            <h2 class="cb2-section__title">
                <span class="dashicons dashicons-admin-plugins"></span>
                <?php esc_html_e('Available connectors', 'convertybot'); ?>
            </h2>
            <p class="cb2-section__desc">
                <?php esc_html_e('Pick a provider, paste your credentials, and start firing events within seconds.', 'convertybot'); ?>
            </p>
        </header>

        <div class="cb2-int-grid" id="convertybot-integrations-grid">
            <?php foreach ($providers as $id => $meta): ?>
                <?php $icon = isset($meta['icon']) ? $meta['icon'] : 'admin-plugins'; ?>
                <article class="cb2-int-card"
                         data-provider="<?php echo esc_attr($id); ?>"
                         data-implemented="<?php echo $meta['implemented'] ? '1' : '0'; ?>"
                         data-kind="<?php echo esc_attr($meta['credentials_kind']); ?>">
                    <header class="cb2-int-card__head">
                        <div class="cb2-int-card__identity">
                            <span class="cb2-int-card__icon dashicons dashicons-<?php echo esc_attr($icon); ?>" aria-hidden="true"></span>
                            <h3 class="cb2-int-card__title"><?php echo esc_html($meta['label']); ?></h3>
                        </div>
                        <span class="cb2-pill cb2-int-card__pill" data-status-pill>
                            <?php esc_html_e('Loading…', 'convertybot'); ?>
                        </span>
                    </header>

                    <p class="cb2-int-card__desc"><?php echo esc_html($meta['description']); ?></p>

                    <div class="cb2-int-card__meta" data-meta hidden>
                        <small></small>
                    </div>

                    <div class="cb2-int-card__actions" data-actions></div>

                    <?php if ($meta['implemented']): ?>
                        <div class="cb2-int-card__modal" data-modal hidden>
                            <p class="cb2-int-card__hint"><?php echo esc_html($meta['hint']); ?></p>

                            <?php if ($meta['credentials_kind'] === 'apikey'): ?>
                                <label class="cb2-int-card__label" for="cb-int-apikey-<?php echo esc_attr($id); ?>">
                                    <?php esc_html_e('API key', 'convertybot'); ?>
                                </label>
                                <input type="password"
                                       id="cb-int-apikey-<?php echo esc_attr($id); ?>"
                                       class="cb2-int-card__input"
                                       data-input-apikey
                                       placeholder="<?php echo esc_attr($meta['placeholder']); ?>"
                                       autocomplete="off" />

                            <?php elseif ($meta['credentials_kind'] === 'webhook_url'): ?>
                                <label class="cb2-int-card__label" for="cb-int-url-<?php echo esc_attr($id); ?>">
                                    <?php esc_html_e('Endpoint URL', 'convertybot'); ?>
                                    <span class="cb2-int-card__required" aria-label="required">*</span>
                                </label>
                                <input type="url"
                                       id="cb-int-url-<?php echo esc_attr($id); ?>"
                                       class="cb2-int-card__input"
                                       data-input-url
                                       placeholder="<?php echo esc_attr($meta['placeholder']); ?>"
                                       autocomplete="off" />

                                <div class="cb2-int-card__hmac">
                                    <label class="cb2-int-card__label" for="cb-int-secret-<?php echo esc_attr($id); ?>">
                                        <?php esc_html_e('HMAC signing secret', 'convertybot'); ?>
                                        <span class="cb2-int-card__optional"><?php esc_html_e('(optional, recommended)', 'convertybot'); ?></span>
                                        <button type="button" class="cb2-int-card__help" data-hmac-help aria-label="<?php esc_attr_e('What is an HMAC secret?', 'convertybot'); ?>">
                                            <span class="dashicons dashicons-editor-help"></span>
                                        </button>
                                    </label>

                                    <div class="cb2-int-card__hmac-explainer" data-hmac-explainer hidden>
                                        <strong><?php esc_html_e('What is an HMAC secret?', 'convertybot'); ?></strong>
                                        <p>
                                            <?php esc_html_e('A shared password used to prove every webhook really came from ConvertyBot (and was not tampered with in transit). When set, we compute', 'convertybot'); ?>
                                            <code>HMAC-SHA256(secret, body)</code>
                                            <?php esc_html_e('and send it in the', 'convertybot'); ?>
                                            <code>X-Convertybot-Signature</code>
                                            <?php esc_html_e('header. Your endpoint recomputes the same hash — if they match, the payload is authentic.', 'convertybot'); ?>
                                        </p>
                                        <p>
                                            <strong><?php esc_html_e('How do I get one?', 'convertybot'); ?></strong>
                                            <?php esc_html_e('You invent it. Any random 32+ character string works. Click', 'convertybot'); ?>
                                            <em><?php esc_html_e('Generate', 'convertybot'); ?></em>
                                            <?php esc_html_e('below, then paste the same string into your webhook receiver (Zapier "secret" field, n8n "Header Auth", etc.). Leave blank to skip signing — traffic is still HTTPS-encrypted.', 'convertybot'); ?>
                                        </p>
                                    </div>

                                    <div class="cb2-int-card__secret-row">
                                        <input type="text"
                                               id="cb-int-secret-<?php echo esc_attr($id); ?>"
                                               class="cb2-int-card__input cb2-int-card__input--secret"
                                               data-input-secret
                                               placeholder="<?php esc_attr_e('Leave blank to skip, or click Generate', 'convertybot'); ?>"
                                               autocomplete="off" />
                                        <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" data-generate-secret>
                                            <span class="dashicons dashicons-randomize"></span>
                                            <?php esc_html_e('Generate', 'convertybot'); ?>
                                        </button>
                                    </div>
                                </div>
                            <?php endif; ?>

                            <div class="cb2-int-card__modal-actions">
                                <button type="button" class="cb2-btn cb2-btn--primary" data-submit-connect>
                                    <span class="dashicons dashicons-yes-alt"></span>
                                    <?php esc_html_e('Connect', 'convertybot'); ?>
                                </button>
                                <button type="button" class="cb2-btn cb2-btn--ghost" data-cancel-connect>
                                    <?php esc_html_e('Cancel', 'convertybot'); ?>
                                </button>
                                <button type="button" class="cb2-btn cb2-btn--link" data-show-samples>
                                    <span class="dashicons dashicons-media-code"></span>
                                    <?php esc_html_e('What gets sent?', 'convertybot'); ?>
                                </button>
                            </div>

                            <div class="cb2-int-card__error" data-modal-error hidden></div>
                        </div>

                        <!-- Activity log + test panel (only meaningful when connected). -->
                        <div class="cb2-int-card__activity" data-activity-panel hidden>
                            <div class="cb2-int-card__activity-head">
                                <strong><?php esc_html_e('Recent activity', 'convertybot'); ?></strong>
                                <span class="cb2-int-card__activity-actions">
                                    <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" data-test-event>
                                        <span class="dashicons dashicons-controls-play"></span>
                                        <?php esc_html_e('Send test event', 'convertybot'); ?>
                                    </button>
                                    <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" data-refresh-activity>
                                        <span class="dashicons dashicons-image-rotate"></span>
                                        <?php esc_html_e('Refresh', 'convertybot'); ?>
                                    </button>
                                </span>
                            </div>
                            <table class="widefat striped cb2-int-card__activity-table" data-activity-table>
                                <thead>
                                    <tr>
                                        <th><?php esc_html_e('When', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Event', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Result', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Status', 'convertybot'); ?></th>
                                        <th><?php esc_html_e('Took', 'convertybot'); ?></th>
                                    </tr>
                                </thead>
                                <tbody data-activity-body>
                                    <tr><td colspan="5"><em><?php esc_html_e('No dispatches yet.', 'convertybot'); ?></em></td></tr>
                                </tbody>
                            </table>
                            <!-- v2.3.4 — "View all" footer. Shown only when there
                                 are more entries than the inline preview can fit
                                 (3). Keeps the card's height consistent across
                                 providers regardless of dispatch volume. -->
                            <div class="cb2-int-card__activity-footer" data-activity-footer hidden>
                                <button type="button" class="cb2-btn cb2-btn--link" data-view-all-activity>
                                    <?php esc_html_e('View all', 'convertybot'); ?>
                                    <span data-activity-extra-count></span>
                                </button>
                            </div>
                        </div>

                        <?php if ($id === 'mailchimp'): ?>
                            <div class="cb2-int-card__listpicker" data-listpicker hidden>
                                <p class="cb2-int-card__hint">
                                    <?php esc_html_e('Pick which Mailchimp audience to push subscribers to:', 'convertybot'); ?>
                                </p>
                                <select data-list-select class="cb2-int-card__input">
                                    <option value=""><?php esc_html_e('Select an audience…', 'convertybot'); ?></option>
                                </select>
                                <div class="cb2-int-card__modal-actions">
                                    <button type="button" class="cb2-btn cb2-btn--primary" data-save-list>
                                        <?php esc_html_e('Save audience', 'convertybot'); ?>
                                    </button>
                                    <button type="button" class="cb2-btn cb2-btn--ghost" data-cancel-list>
                                        <?php esc_html_e('Cancel', 'convertybot'); ?>
                                    </button>
                                </div>
                            </div>
                        <?php endif; ?>
                    <?php endif; ?>
                </article>
            <?php endforeach; ?>
        </div>
    </section>

    <!-- v2.3.4 — shared "All activity" modal. One modal serves every
         provider card; the card that opened it stamps its provider name
         + full row list when triggered. Pagination keeps the modal usable
         even when an integration accumulates hundreds of entries. -->
    <div id="convertybot-activity-modal" hidden>
        <div class="convertybot-activity-overlay" data-activity-close></div>
        <aside class="convertybot-activity-panel" role="dialog" aria-labelledby="cb-activity-title">
            <header class="convertybot-activity-head">
                <h2 id="cb-activity-title"><?php esc_html_e('All recent activity', 'convertybot'); ?></h2>
                <button type="button" class="convertybot-activity-close" data-activity-close aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">×</button>
            </header>
            <p class="description" data-activity-modal-desc>
                <?php esc_html_e('Full dispatch history (last 100, newest first).', 'convertybot'); ?>
            </p>
            <div class="convertybot-activity-tablewrap">
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th><?php esc_html_e('When', 'convertybot'); ?></th>
                            <th><?php esc_html_e('Event', 'convertybot'); ?></th>
                            <th><?php esc_html_e('Result', 'convertybot'); ?></th>
                            <th><?php esc_html_e('Status', 'convertybot'); ?></th>
                            <th><?php esc_html_e('Took', 'convertybot'); ?></th>
                        </tr>
                    </thead>
                    <tbody data-activity-modal-body>
                        <tr><td colspan="5"><em><?php esc_html_e('Loading…', 'convertybot'); ?></em></td></tr>
                    </tbody>
                </table>
            </div>
            <footer class="convertybot-activity-pagination" data-activity-pagination hidden>
                <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" data-activity-prev>
                    <span class="dashicons dashicons-arrow-left-alt2"></span>
                    <?php esc_html_e('Previous', 'convertybot'); ?>
                </button>
                <span class="convertybot-activity-pageinfo" data-activity-pageinfo>—</span>
                <button type="button" class="cb2-btn cb2-btn--ghost cb2-btn--sm" data-activity-next>
                    <?php esc_html_e('Next', 'convertybot'); ?>
                    <span class="dashicons dashicons-arrow-right-alt2"></span>
                </button>
            </footer>
        </aside>
    </div>

    <!-- "What gets sent?" sample-payloads drawer (one shared modal). -->
    <div id="convertybot-samples-drawer" hidden>
        <div class="convertybot-samples-overlay" data-samples-close></div>
        <aside class="convertybot-samples-panel" role="dialog" aria-labelledby="cb-samples-title">
            <header class="convertybot-samples-head">
                <h2 id="cb-samples-title"><?php esc_html_e('Sample event payloads', 'convertybot'); ?></h2>
                <button type="button" class="convertybot-samples-close" data-samples-close aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">×</button>
            </header>
            <p class="description">
                <?php esc_html_e('These are the exact JSON payloads we POST to your endpoint or push to your provider. Use them to design your downstream automation.', 'convertybot'); ?>
            </p>
            <div class="convertybot-samples-events" data-samples-list>
                <em><?php esc_html_e('Loading…', 'convertybot'); ?></em>
            </div>
        </aside>
    </div>
</div>

<style>
/* ============================================================
   ConvertyBot Integrations — cb2 design (v2.3.1)
   Matches the visual language of the Subscription/Configuration
   pages: soft shadows, rounded corners, accent purple (#3b5bff).
   ============================================================ */

.cb2-integrations { max-width: 1280px; }

/* ---- Hero header ------------------------------------------ */
.cb2-integrations .cb2-hero--integrations {
    background: linear-gradient(135deg, #5b6cff 0%, #8b5cf6 50%, #ec4899 100%);
    color: #fff;
    border-radius: 16px;
    padding: 32px 36px;
    box-shadow: 0 12px 32px rgba(91, 108, 255, 0.25);
    margin: 0 0 24px 0;
}
.cb2-integrations .cb2-hero__eyebrow {
    font-size: 11px;
    font-weight: 700;
    letter-spacing: 0.12em;
    text-transform: uppercase;
    opacity: 0.92;
    display: inline-flex;
    align-items: center;
    gap: 6px;
    margin-bottom: 6px;
}
.cb2-integrations .cb2-hero__plan-name {
    color: #fff !important;
    font-size: 26px;
    margin: 0 0 6px 0;
    font-weight: 700;
    letter-spacing: -0.01em;
}
.cb2-integrations .cb2-hero__subtitle {
    margin: 0;
    opacity: 0.92;
    font-size: 14px;
    max-width: 640px;
    line-height: 1.55;
}

/* ---- Section shell --------------------------------------- */
.cb2-integrations .cb2-section {
    background: #fff;
    border-radius: 14px;
    padding: 24px 28px;
    margin: 16px 0 24px;
    box-shadow: 0 1px 3px rgba(15, 23, 42, 0.06), 0 0 0 1px rgba(15, 23, 42, 0.04);
}
.cb2-integrations .cb2-section__head { margin-bottom: 16px; }
.cb2-integrations .cb2-section__title {
    display: inline-flex;
    align-items: center;
    gap: 8px;
    font-size: 18px;
    font-weight: 700;
    margin: 0 0 4px 0;
    color: #111827;
}
.cb2-integrations .cb2-section__title .dashicons { color: #3b5bff; }
.cb2-integrations .cb2-section__desc {
    color: #6b7280;
    font-size: 13.5px;
    margin: 0;
}

/* ---- Provider cards -------------------------------------- */
.cb2-int-grid {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(360px, 1fr));
    gap: 16px;
    margin-top: 12px;
}
.cb2-int-card {
    background: #fff;
    border: 1px solid #e5e7eb;
    border-radius: 12px;
    padding: 20px;
    transition: box-shadow 0.15s ease, border-color 0.15s ease, transform 0.15s ease;
    display: flex;
    flex-direction: column;
}
.cb2-int-card:hover {
    box-shadow: 0 6px 20px rgba(59, 91, 255, 0.08);
    border-color: #c7d2fe;
}
.cb2-int-card__head {
    display: flex;
    justify-content: space-between;
    align-items: flex-start;
    gap: 12px;
    margin-bottom: 8px;
}
.cb2-int-card__identity {
    display: inline-flex;
    align-items: center;
    gap: 10px;
}
.cb2-int-card__icon {
    width: 36px;
    height: 36px;
    border-radius: 8px;
    background: linear-gradient(135deg, #eef2ff, #f5f3ff);
    color: #3b5bff;
    display: inline-flex;
    align-items: center;
    justify-content: center;
    font-size: 20px;
}
.cb2-int-card__title {
    margin: 0;
    font-size: 15.5px;
    font-weight: 700;
    color: #111827;
}
.cb2-int-card__desc {
    color: #4b5563;
    font-size: 13px;
    line-height: 1.5;
    margin: 0 0 12px 0;
}
.cb2-int-card__meta {
    color: #6b7280;
    font-size: 12px;
    margin: 6px 0;
}
.cb2-int-card__actions { margin-top: auto; }

/* ---- Pills ----------------------------------------------- */
.cb2-integrations .cb2-pill {
    display: inline-flex;
    align-items: center;
    gap: 4px;
    font-size: 10.5px;
    font-weight: 700;
    letter-spacing: 0.06em;
    text-transform: uppercase;
    padding: 4px 10px;
    border-radius: 9999px;
    background: #f3f4f6;
    color: #4b5563;
    border: 1px solid #e5e7eb;
    white-space: nowrap;
}
.cb2-integrations .cb2-pill.is-connected {
    background: linear-gradient(135deg, #d1fae5, #a7f3d0);
    color: #065f46;
    border-color: #6ee7b7;
}
.cb2-integrations .cb2-pill.is-error {
    background: #fee2e2;
    color: #991b1b;
    border-color: #fca5a5;
}
.cb2-integrations .cb2-pill.is-locked {
    background: #fef3c7;
    color: #92400e;
    border-color: #fde68a;
}

/* ---- Buttons --------------------------------------------- */
.cb2-integrations .cb2-btn {
    display: inline-flex;
    align-items: center;
    gap: 5px;
    appearance: none;
    border: 1px solid transparent;
    border-radius: 8px;
    padding: 8px 14px;
    font-size: 13px;
    font-weight: 600;
    cursor: pointer;
    transition: all 0.15s ease;
    text-decoration: none;
    line-height: 1.2;
}
.cb2-integrations .cb2-btn--primary {
    background: linear-gradient(135deg, #3b5bff, #6366f1);
    color: #fff !important;
    box-shadow: 0 2px 6px rgba(59, 91, 255, 0.3);
}
.cb2-integrations .cb2-btn--primary:hover:not(:disabled) {
    box-shadow: 0 4px 14px rgba(59, 91, 255, 0.4);
    transform: translateY(-1px);
}
.cb2-integrations .cb2-btn--ghost {
    background: #fff;
    color: #374151;
    border-color: #e5e7eb;
}
.cb2-integrations .cb2-btn--ghost:hover:not(:disabled) {
    background: #f9fafb;
    border-color: #d1d5db;
}
.cb2-integrations .cb2-btn--link {
    background: transparent;
    color: #3b5bff;
    padding: 8px 6px;
    border-color: transparent;
}
.cb2-integrations .cb2-btn--link:hover { color: #1e40af; text-decoration: underline; }
.cb2-integrations .cb2-btn--sm { padding: 5px 10px; font-size: 12px; }
.cb2-integrations .cb2-btn--danger {
    background: #fff;
    color: #b91c1c;
    border-color: #fca5a5;
}
.cb2-integrations .cb2-btn--danger:hover { background: #fef2f2; }
.cb2-integrations .cb2-btn:disabled {
    opacity: 0.55;
    cursor: not-allowed;
}

/* ---- Modal / connect form -------------------------------- */
.cb2-int-card__modal,
.cb2-int-card__listpicker {
    margin-top: 14px;
    padding: 16px;
    background: linear-gradient(135deg, #fafbff, #f8faff);
    border: 1px solid #e0e7ff;
    border-radius: 10px;
}
.cb2-int-card__hint {
    font-size: 12.5px;
    color: #4b5563;
    margin: 0 0 10px 0;
    line-height: 1.5;
}
.cb2-int-card__label {
    display: block;
    font-size: 12px;
    font-weight: 600;
    color: #374151;
    margin-bottom: 4px;
    letter-spacing: 0.02em;
}
.cb2-int-card__required { color: #ef4444; font-weight: 700; }
.cb2-int-card__optional { color: #6b7280; font-weight: 400; font-size: 11px; }
.cb2-int-card__input {
    width: 100%;
    box-sizing: border-box;
    border: 1px solid #d1d5db;
    border-radius: 6px;
    padding: 8px 10px;
    font-size: 13px;
    background: #fff;
    transition: border-color 0.15s ease, box-shadow 0.15s ease;
    font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif;
}
.cb2-int-card__input:focus {
    outline: none;
    border-color: #3b5bff;
    box-shadow: 0 0 0 3px rgba(59, 91, 255, 0.12);
}
.cb2-int-card__input--secret { font-family: "SFMono-Regular", Consolas, monospace; font-size: 12px; }

.cb2-int-card__hmac { margin-top: 12px; }
.cb2-int-card__help {
    background: transparent;
    border: 0;
    padding: 0;
    cursor: pointer;
    color: #6b7280;
    vertical-align: middle;
}
.cb2-int-card__help:hover { color: #3b5bff; }
.cb2-int-card__help .dashicons { font-size: 16px; width: 16px; height: 16px; }

.cb2-int-card__hmac-explainer {
    background: #fff;
    border: 1px solid #e0e7ff;
    border-left: 3px solid #3b5bff;
    border-radius: 6px;
    padding: 10px 12px;
    margin: 6px 0 10px 0;
    font-size: 12.5px;
    line-height: 1.55;
    color: #374151;
}
.cb2-int-card__hmac-explainer strong { color: #111827; }
.cb2-int-card__hmac-explainer p { margin: 4px 0; }
.cb2-int-card__hmac-explainer code {
    background: #f3f4f6;
    padding: 1px 5px;
    border-radius: 3px;
    font-size: 11px;
    color: #1f2937;
}

.cb2-int-card__secret-row {
    display: flex;
    gap: 6px;
    align-items: stretch;
}
.cb2-int-card__secret-row .cb2-int-card__input { flex: 1; }

.cb2-int-card__modal-actions {
    display: flex;
    gap: 8px;
    flex-wrap: wrap;
    align-items: center;
    margin-top: 12px;
}
.cb2-int-card__error {
    color: #991b1b;
    background: #fef2f2;
    border: 1px solid #fca5a5;
    border-radius: 6px;
    padding: 8px 10px;
    margin-top: 10px;
    font-size: 12.5px;
}

/* ---- Activity panel -------------------------------------- */
.cb2-int-card__activity {
    margin-top: 14px;
    padding-top: 14px;
    border-top: 1px dashed #e5e7eb;
}
.cb2-int-card__activity-head {
    display: flex;
    justify-content: space-between;
    align-items: center;
    gap: 8px;
    margin-bottom: 8px;
}
.cb2-int-card__activity-head strong { color: #111827; font-size: 13px; }
.cb2-int-card__activity-actions { display: inline-flex; gap: 6px; flex-wrap: wrap; }
.cb2-int-card__activity-table {
    font-size: 12px;
    border-radius: 6px;
    overflow: hidden;
}
.cb2-int-card__activity-table code {
    background: #f3f4f6;
    padding: 1px 5px;
    border-radius: 3px;
    font-size: 11px;
}
/* v2.3.4 — "View all" footer under the inline preview. */
.cb2-int-card__activity-footer {
    margin-top: 8px;
    text-align: center;
}
.cb2-int-card__activity-footer .cb2-btn {
    font-size: 12.5px;
}
.cb2-int-card__activity-footer .cb2-btn span[data-activity-extra-count] {
    color: #6b7280;
    font-weight: 400;
}

/* ---- Activity modal (v2.3.4) ----------------------------- */
#convertybot-activity-modal { position: fixed; inset: 0; z-index: 100060; }
#convertybot-activity-modal .convertybot-activity-overlay {
    position: absolute; inset: 0;
    background: rgba(15, 23, 42, 0.55);
    backdrop-filter: blur(2px);
    animation: cb-fade-in 0.18s ease-out;
}
#convertybot-activity-modal .convertybot-activity-panel {
    position: relative;
    margin: 5vh auto;
    width: 880px;
    max-width: 94vw;
    max-height: 88vh;
    background: #fff;
    border-radius: 12px;
    box-shadow: 0 20px 60px rgba(15, 23, 42, 0.25);
    padding: 22px 26px;
    display: flex;
    flex-direction: column;
    animation: cb-modal-in 0.18s ease-out;
}
@keyframes cb-modal-in {
    from { transform: translateY(8px); opacity: 0; }
    to   { transform: translateY(0);   opacity: 1; }
}
#convertybot-activity-modal .convertybot-activity-head {
    display: flex; align-items: center; justify-content: space-between;
    margin: 0 0 6px;
}
#convertybot-activity-modal .convertybot-activity-head h2 {
    margin: 0;
    font-size: 16px;
    color: #111827;
}
#convertybot-activity-modal .convertybot-activity-close {
    background: transparent; border: 0; cursor: pointer;
    width: 32px; height: 32px; border-radius: 6px;
    color: #6b7280; font-size: 24px; line-height: 1;
}
#convertybot-activity-modal .convertybot-activity-close:hover { background: #f3f4f6; color: #111827; }
#convertybot-activity-modal .description {
    margin: 0 0 12px;
    color: #6b7280;
    font-size: 12.5px;
}
#convertybot-activity-modal .convertybot-activity-tablewrap {
    flex: 1;
    overflow-y: auto;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
}
#convertybot-activity-modal .convertybot-activity-tablewrap table {
    width: 100%;
    border: 0;
}
#convertybot-activity-modal .convertybot-activity-tablewrap thead th {
    position: sticky;
    top: 0;
    background: #fafbff;
    z-index: 1;
}
#convertybot-activity-modal .convertybot-activity-pagination {
    display: flex;
    align-items: center;
    justify-content: space-between;
    padding-top: 12px;
    border-top: 1px solid #f3f4f6;
    margin-top: 12px;
}
#convertybot-activity-modal .convertybot-activity-pageinfo {
    font-size: 12.5px;
    color: #4b5563;
}
#convertybot-activity-modal [disabled] {
    opacity: 0.45;
    cursor: not-allowed;
}

/* ---- Samples drawer (wider, cleaner) --------------------- */
#convertybot-samples-drawer { position: fixed; inset: 0; z-index: 100050; }
#convertybot-samples-drawer .convertybot-samples-overlay {
    position: absolute; inset: 0;
    background: rgba(15, 23, 42, 0.5);
    backdrop-filter: blur(2px);
    animation: cb-fade-in 0.18s ease-out;
}
#convertybot-samples-drawer .convertybot-samples-panel {
    position: absolute; top: 0; right: 0; bottom: 0;
    width: 640px;
    max-width: 92vw;
    background: #fff;
    box-shadow: -8px 0 32px rgba(15, 23, 42, 0.18);
    padding: 24px 28px;
    overflow-y: auto;
    animation: cb-slide-in 0.22s cubic-bezier(0.2, 0.9, 0.25, 1.05);
}
@keyframes cb-fade-in { from { opacity: 0; } to { opacity: 1; } }
@keyframes cb-slide-in { from { transform: translateX(32px); opacity: 0; } to { transform: translateX(0); opacity: 1; } }

#convertybot-samples-drawer .convertybot-samples-head {
    display: flex; justify-content: space-between; align-items: center;
    margin-bottom: 8px;
}
#convertybot-samples-drawer .convertybot-samples-head h2 {
    margin: 0;
    font-size: 18px;
    font-weight: 700;
    color: #111827;
}
#convertybot-samples-drawer .convertybot-samples-close {
    background: transparent; border: 0; font-size: 24px; line-height: 1;
    color: #9ca3af; cursor: pointer; padding: 4px 8px; border-radius: 6px;
}
#convertybot-samples-drawer .convertybot-samples-close:hover { background: #f3f4f6; color: #111827; }

#convertybot-samples-drawer details {
    margin: 10px 0;
    border: 1px solid #e5e7eb;
    border-radius: 8px;
    padding: 10px 12px;
    background: #fafbff;
}
#convertybot-samples-drawer details[open] { background: #fff; border-color: #c7d2fe; }
#convertybot-samples-drawer summary {
    cursor: pointer;
    font-size: 13px;
    padding: 4px 0;
    outline: none;
}
#convertybot-samples-drawer summary strong { color: #111827; }
#convertybot-samples-drawer pre {
    background: #0f172a;
    color: #e2e8f0;
    padding: 14px;
    border-radius: 6px;
    overflow: auto;
    max-height: 320px;
    font-size: 12px;
    margin-top: 8px;
    line-height: 1.5;
}
#convertybot-samples-drawer .convertybot-samples-empty {
    padding: 28px 14px;
    text-align: center;
    color: #6b7280;
    font-size: 13px;
    border: 1px dashed #e5e7eb;
    border-radius: 10px;
    margin-top: 8px;
}

/* ---- Responsive ------------------------------------------ */
@media (max-width: 640px) {
    .cb2-integrations .cb2-hero--integrations { padding: 24px; }
    .cb2-integrations .cb2-hero__plan-name { font-size: 22px; }
    .cb2-int-grid { grid-template-columns: 1fr; }
    .cb2-int-card__modal-actions { flex-direction: column; align-items: stretch; }
    .cb2-int-card__modal-actions .cb2-btn { justify-content: center; }
}
</style>

<script>
(function() {
    var ajaxUrl = <?php echo wp_json_encode($ajax_url); ?>;
    var nonce   = <?php echo wp_json_encode($nonce); ?>;

    function $(sel, root) { return (root || document).querySelector(sel); }
    function $$(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }

    function ajax(action, data) {
        var body = new URLSearchParams();
        body.append('action', action);
        body.append('nonce', nonce);
        Object.keys(data || {}).forEach(function (k) { body.append(k, data[k]); });
        return fetch(ajaxUrl, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: body.toString(),
        }).then(function (r) { return r.json(); });
    }

    function setBanner(html, type) {
        var el = $('#convertybot-integrations-banner');
        if (!html) { el.innerHTML = ''; return; }
        var cls = type === 'error' ? 'notice-error' : 'notice-success';
        el.innerHTML = '<div class="notice ' + cls + ' is-dismissible" style="margin: 12px 0;"><p>' + html + '</p></div>';
    }

    // v2.3.1 — when the connect form opens, hide the [data-actions] block so
    // the merchant doesn't see two Connect buttons (one in actions, one in
    // the modal). Restored on cancel/success/disconnect.
    function openConnectForm(card) {
        var modal = $('[data-modal]', card);
        var actions = $('[data-actions]', card);
        if (modal) modal.hidden = false;
        if (actions) actions.style.display = 'none';
        var firstInput = $('[data-input-url], [data-input-apikey]', card);
        if (firstInput) setTimeout(function () { firstInput.focus(); }, 30);
    }
    function closeConnectForm(card) {
        var modal = $('[data-modal]', card);
        var actions = $('[data-actions]', card);
        var errBox = $('[data-modal-error]', card);
        if (modal) modal.hidden = true;
        if (actions) actions.style.display = '';
        if (errBox) { errBox.hidden = true; errBox.textContent = ''; }
    }

    function renderCard(card, rec) {
        var pill = $('[data-status-pill]', card);
        var actions = $('[data-actions]', card);
        var metaWrap = $('[data-meta]', card);
        var implemented = card.getAttribute('data-implemented') === '1';
        var allowed = rec ? rec.allowedOnPlan : false;

        if (!allowed) {
            pill.textContent = (rec && rec.requiresPlan === 'business') ? 'Upgrade to Business' : 'Upgrade to Pro';
            pill.className = 'cb2-pill cb2-int-card__pill is-locked';
            actions.innerHTML = '<button class="cb2-btn cb2-btn--ghost" disabled>' +
                '<span class="dashicons dashicons-lock"></span> Upgrade required</button>';
            return;
        }
        if (!implemented) {
            pill.textContent = 'Coming soon';
            pill.className = 'cb2-pill cb2-int-card__pill';
            actions.innerHTML = '<button class="cb2-btn cb2-btn--ghost" disabled>Coming soon</button>';
            return;
        }

        var status = rec ? rec.status : 'disconnected';
        if (status === 'connected') {
            pill.textContent = 'Connected';
            pill.className = 'cb2-pill cb2-int-card__pill is-connected';
            var html = '<button type="button" class="cb2-btn cb2-btn--danger" data-action-disconnect>' +
                '<span class="dashicons dashicons-trash"></span> Disconnect</button>';
            if (card.getAttribute('data-provider') === 'mailchimp') {
                html = '<button type="button" class="cb2-btn cb2-btn--ghost" data-action-configure>' +
                    '<span class="dashicons dashicons-list-view"></span> Configure list</button> ' + html;
            }
            actions.innerHTML = html;
        } else if (status === 'error') {
            pill.textContent = 'Error';
            pill.className = 'cb2-pill cb2-int-card__pill is-error';
            actions.innerHTML = '<button type="button" class="cb2-btn cb2-btn--primary" data-action-connect>' +
                '<span class="dashicons dashicons-update"></span> Reconnect</button>';
        } else {
            pill.textContent = 'Disconnected';
            pill.className = 'cb2-pill cb2-int-card__pill';
            actions.innerHTML = '<button type="button" class="cb2-btn cb2-btn--primary" data-action-connect>' +
                '<span class="dashicons dashicons-admin-links"></span> Connect</button>';
        }

        if (rec && rec.dispatchCount !== undefined) {
            metaWrap.hidden = false;
            var ts = rec.lastHealthCheckAt ? ' · Last check ' + new Date(rec.lastHealthCheckAt).toLocaleString() : '';
            $('small', metaWrap).textContent = 'Dispatched ' + rec.dispatchCount + ' event(s)' + ts;
        }
    }

    function refreshList() {
        return ajax('convertybot_integrations_list').then(function (resp) {
            // v2.3.1 — backend now returns 403 subscription_inactive when the
            // shop is cancelled past its grace period. Render a locked state
            // over every card instead of silently leaving "Loading…" pills.
            if (resp && resp.success === false && resp.data) {
                var errCode = String(resp.data.error || '').toLowerCase();
                if (errCode.indexOf('subscription_inactive') !== -1 || resp.data.status === 403) {
                    lockAllCards('inactive');
                    return;
                }
            }
            var integrations = (resp && resp.success && resp.data && resp.data.integrations) || [];
            var byProvider = {};
            integrations.forEach(function (r) { byProvider[r.provider] = r; });
            $$('.cb2-int-card').forEach(function (card) {
                renderCard(card, byProvider[card.getAttribute('data-provider')]);
            });
        }).catch(function (err) {
            setBanner('Failed to load integrations: ' + err.message, 'error');
        });
    }

    // v2.3.1 — used when the backend signals the subscription is inactive.
    // Hard-locks every connector card with a "Reactivate subscription" CTA
    // and hides any open Connect forms / activity panels.
    function lockAllCards(reason) {
        var subUrl = <?php echo wp_json_encode(admin_url('admin.php?page=convertybot-subscription')); ?>;
        var msg = (reason === 'inactive')
            ? 'Subscription ended — reactivate to restore integrations.'
            : 'Integrations are currently unavailable on your plan.';
        $$('.cb2-int-card').forEach(function (card) {
            var pill = $('[data-status-pill]', card);
            var actions = $('[data-actions]', card);
            var modal = $('[data-modal]', card);
            var activity = $('[data-activity-panel]', card);
            if (modal)    modal.hidden = true;
            if (activity) activity.hidden = true;
            pill.textContent = 'Paused';
            pill.className = 'cb2-pill cb2-int-card__pill is-locked';
            actions.style.display = '';
            actions.innerHTML = '<a href="' + subUrl + '" class="cb2-btn cb2-btn--primary">' +
                '<span class="dashicons dashicons-update"></span> Reactivate subscription</a>';
        });
        setBanner(msg, 'error');
    }

    // ----- Event delegation ---------------------------------------------------
    document.addEventListener('click', function (ev) {
        var card = ev.target.closest('.cb2-int-card');
        if (!card) return;
        var provider = card.getAttribute('data-provider');
        var modal = $('[data-modal]', card);
        var listpicker = $('[data-listpicker]', card);

        if (ev.target.closest('[data-action-connect]')) {
            openConnectForm(card);
        }
        if (ev.target.closest('[data-cancel-connect]')) {
            closeConnectForm(card);
        }
        if (ev.target.closest('[data-hmac-help]')) {
            ev.preventDefault();
            var exp = $('[data-hmac-explainer]', card);
            if (exp) exp.hidden = !exp.hidden;
        }
        if (ev.target.closest('[data-generate-secret]')) {
            ev.preventDefault();
            var inp = $('[data-input-secret]', card);
            if (inp) inp.value = generateSecret(40);
        }
        if (ev.target.closest('[data-submit-connect]')) {
            var btn = ev.target.closest('[data-submit-connect]');
            var kind = card.getAttribute('data-kind');
            var connectArgs = { provider: provider };
            var errBox = $('[data-modal-error]', card);

            if (kind === 'webhook_url') {
                var url = $('[data-input-url]', card).value.trim();
                if (!url) {
                    errBox.hidden = false; errBox.textContent = 'Endpoint URL is required.';
                    return;
                }
                connectArgs.url = url;
                var secEl = $('[data-input-secret]', card);
                if (secEl && secEl.value.trim()) connectArgs.secret = secEl.value.trim();
            } else {
                var apiKey = $('[data-input-apikey]', card).value.trim();
                if (!apiKey) {
                    errBox.hidden = false; errBox.textContent = 'API key is required.';
                    return;
                }
                connectArgs.apiKey = apiKey;
            }
            btn.disabled = true;
            var origLabel = btn.innerHTML;
            btn.innerHTML = '<span class="dashicons dashicons-update"></span> Connecting…';
            ajax('convertybot_integration_connect', connectArgs).then(function (resp) {
                btn.disabled = false; btn.innerHTML = origLabel;
                if (!resp.success) {
                    var err = (resp.data && (resp.data.error || (resp.data.data && resp.data.data.error))) || 'Connection failed';
                    errBox.hidden = false; errBox.textContent = err;
                    return;
                }
                closeConnectForm(card);
                if (provider === 'mailchimp' && resp.data && resp.data.audiences) {
                    populateAudiences(card, resp.data.audiences);
                    listpicker.hidden = false;
                } else {
                    setBanner('Connected to ' + provider + '.', 'success');
                    refreshList();
                }
            });
        }

        // v2.2.1 — observability buttons (test event, activity refresh, samples drawer)
        if (ev.target.closest('[data-test-event]')) {
            var tbtn = ev.target.closest('[data-test-event]');
            tbtn.disabled = true;
            var tOrig = tbtn.innerHTML;
            tbtn.innerHTML = '<span class="dashicons dashicons-update"></span> Sending…';
            ajax('convertybot_integration_test', { provider: provider, event: 'chat.session_ended' }).then(function (resp) {
                tbtn.disabled = false;
                tbtn.innerHTML = tOrig;
                if (resp.success) {
                    var d = resp.data || {};
                    var bits = ['Test fired'];
                    if (d.statusCode) bits.push('HTTP ' + d.statusCode);
                    if (d.durationMs !== undefined) bits.push(d.durationMs + 'ms');
                    setBanner(provider + ' — ' + bits.join(' · '), d.ok === false ? 'error' : 'success');
                } else {
                    var msg = (resp.data && resp.data.error) || 'Test failed';
                    setBanner(provider + ' test failed — ' + msg, 'error');
                }
                loadActivity(card, provider);
            });
        }
        if (ev.target.closest('[data-refresh-activity]')) {
            loadActivity(card, provider);
        }
        if (ev.target.closest('[data-show-samples]')) {
            ev.preventDefault();
            openSamplesDrawer();
        }
        if (ev.target.closest('[data-action-disconnect]')) {
            if (!window.confirm('Disconnect ' + provider + '?')) return;
            ajax('convertybot_integration_disconnect', { provider: provider }).then(function () {
                setBanner('Disconnected ' + provider + '.', 'success');
                refreshList();
            });
        }
        if (ev.target.closest('[data-action-configure]')) {
            ajax('convertybot_integration_audiences').then(function (resp) {
                if (!resp.success) {
                    setBanner('Failed to load audiences: ' + ((resp.data && resp.data.error) || ''), 'error');
                    return;
                }
                populateAudiences(card, (resp.data && resp.data.audiences) || []);
                listpicker.hidden = false;
            });
        }
        if (ev.target.closest('[data-cancel-list]')) {
            listpicker.hidden = true;
        }
        if (ev.target.closest('[data-save-list]')) {
            var sbtn = ev.target.closest('[data-save-list]');
            var listId = $('[data-list-select]', card).value;
            if (!listId) return;
            sbtn.disabled = true;
            ajax('convertybot_integration_configure', { provider: provider, listId: listId }).then(function (resp) {
                sbtn.disabled = false;
                if (resp.success) {
                    listpicker.hidden = true;
                    setBanner('Mailchimp audience saved.', 'success');
                    refreshList();
                } else {
                    setBanner('Failed to save list: ' + ((resp.data && resp.data.error) || ''), 'error');
                }
            });
        }
    });

    // v2.3.1 — crypto-strong random HMAC secret, hex-encoded.
    function generateSecret(lengthChars) {
        var n = Math.max(16, lengthChars || 40);
        var bytes = new Uint8Array(Math.ceil(n / 2));
        (window.crypto || window.msCrypto).getRandomValues(bytes);
        return Array.prototype.map.call(bytes, function (b) {
            return ('0' + b.toString(16)).slice(-2);
        }).join('').slice(0, n);
    }

    function populateAudiences(card, audiences) {
        var sel = $('[data-list-select]', card);
        sel.innerHTML = '<option value="">Select an audience…</option>';
        audiences.forEach(function (a) {
            var opt = document.createElement('option');
            opt.value = a.id;
            opt.textContent = a.name + ' (' + a.memberCount + ' members)';
            sel.appendChild(opt);
        });
    }

    // ----- Activity log -------------------------------------------------------
    function fmtTimeAgo(iso) {
        var d = new Date(iso);
        var diff = (Date.now() - d.getTime()) / 1000;
        if (diff < 60)   return Math.round(diff) + 's ago';
        if (diff < 3600) return Math.round(diff / 60) + 'm ago';
        if (diff < 86400) return Math.round(diff / 3600) + 'h ago';
        return d.toLocaleDateString();
    }

    // v2.3.4 — render only the 3 newest entries inline; expose the rest
    // through a "View all" button that opens a shared modal. Backend
    // already returns rows sorted newest-first, so slice(0, 3) gives the
    // freshest dispatches without any extra sorting.
    var INLINE_ACTIVITY_LIMIT = 3;

    function renderActivityRow(e) {
        var okBadge = e.ok
            ? '<span style="color:#065f46;background:#d1fae5;padding:2px 7px;border-radius:9999px;font-size:11px;font-weight:600;">OK</span>'
            : '<span style="color:#991b1b;background:#fee2e2;padding:2px 7px;border-radius:9999px;font-size:11px;font-weight:600;">FAIL</span>';
        var status = e.status || (e.statusCode != null ? ('HTTP ' + e.statusCode) : (e.ok ? 'Success' : (e.errorSnippet ? 'Failed' : '—')));
        var snippet = e.responseSnippet || e.errorSnippet || '';
        if (snippet.length > 80) snippet = snippet.slice(0, 80) + '…';
        return '<tr>' +
            '<td title="' + escapeHtml(e.createdAt || '') + '">' + escapeHtml(fmtTimeAgo(e.createdAt)) + '</td>' +
            '<td><code>' + escapeHtml(e.eventName) + '</code></td>' +
            '<td>' + okBadge + (snippet ? ' <small style="color:#6b7280">' + escapeHtml(snippet) + '</small>' : '') + '</td>' +
            '<td>' + escapeHtml(status) + '</td>' +
            '<td>' + (e.durationMs != null ? e.durationMs + 'ms' : '—') + '</td>' +
        '</tr>';
    }

    // Per-card cache of the latest fetched entries so "View all" doesn't
    // need a second network round-trip.
    var activityCache = Object.create(null);

    // v2.3.4 — fetch up to 100 rows so the modal pagination has real
    // depth without a second round-trip; inline preview still shows just
    // the 3 newest.
    var ACTIVITY_FETCH_LIMIT = 100;
    var ACTIVITY_PAGE_SIZE   = 10;

    function loadActivity(card, provider) {
        var panel  = $('[data-activity-panel]', card);
        var body   = $('[data-activity-body]', card);
        var footer = $('[data-activity-footer]', card);
        var extra  = $('[data-activity-extra-count]', card);
        if (!panel || !body) return;
        panel.hidden = false;
        body.innerHTML = '<tr><td colspan="5"><em>Loading…</em></td></tr>';
        if (footer) footer.hidden = true;
        ajax('convertybot_integration_activity', { provider: provider, limit: ACTIVITY_FETCH_LIMIT }).then(function (resp) {
            var entries = (resp && resp.success && resp.data && (resp.data.entries || (resp.data.data && resp.data.data.entries))) || [];
            activityCache[provider] = entries;
            if (!entries.length) {
                body.innerHTML = '<tr><td colspan="5"><em>No dispatches yet — fire a test event to confirm the connection.</em></td></tr>';
                if (footer) footer.hidden = true;
                return;
            }
            body.innerHTML = entries.slice(0, INLINE_ACTIVITY_LIMIT).map(renderActivityRow).join('');
            var hidden = entries.length - INLINE_ACTIVITY_LIMIT;
            if (footer) {
                if (hidden > 0) {
                    if (extra) extra.textContent = ' (' + hidden + ' more)';
                    footer.hidden = false;
                    footer.setAttribute('data-provider', provider);
                } else {
                    footer.hidden = true;
                }
            }
        });
    }

    // ----- Shared "all activity" modal with pagination ----------------------
    var modalState = { provider: null, page: 0 };

    function renderActivityModalPage() {
        var modal = document.getElementById('convertybot-activity-modal');
        if (!modal) return;
        var entries = activityCache[modalState.provider] || [];
        var total   = entries.length;
        var pageCount = Math.max(1, Math.ceil(total / ACTIVITY_PAGE_SIZE));
        if (modalState.page >= pageCount) modalState.page = pageCount - 1;
        if (modalState.page < 0) modalState.page = 0;

        var start = modalState.page * ACTIVITY_PAGE_SIZE;
        var slice = entries.slice(start, start + ACTIVITY_PAGE_SIZE);

        var bodyEl = modal.querySelector('[data-activity-modal-body]');
        if (bodyEl) {
            bodyEl.innerHTML = slice.length
                ? slice.map(renderActivityRow).join('')
                : '<tr><td colspan="5"><em>No dispatches yet.</em></td></tr>';
        }

        var pag      = modal.querySelector('[data-activity-pagination]');
        var pageInfo = modal.querySelector('[data-activity-pageinfo]');
        var prevBtn  = modal.querySelector('[data-activity-prev]');
        var nextBtn  = modal.querySelector('[data-activity-next]');
        if (pag) {
            pag.hidden = total <= ACTIVITY_PAGE_SIZE;
            if (pageInfo) {
                pageInfo.textContent = 'Page ' + (modalState.page + 1) + ' of ' + pageCount +
                    ' · showing ' + (start + 1) + '–' + Math.min(start + ACTIVITY_PAGE_SIZE, total) + ' of ' + total;
            }
            if (prevBtn) prevBtn.disabled = modalState.page === 0;
            if (nextBtn) nextBtn.disabled = modalState.page >= pageCount - 1;
        }

        var descEl = modal.querySelector('[data-activity-modal-desc]');
        if (descEl) {
            descEl.textContent = total + ' dispatch' + (total === 1 ? '' : 'es') + ' (newest first, last 100 retained).';
        }
    }

    function openActivityModal(provider) {
        var modal = document.getElementById('convertybot-activity-modal');
        if (!modal) return;
        modalState.provider = provider;
        modalState.page = 0;
        var titleEl = modal.querySelector('#cb-activity-title');
        if (titleEl) {
            var pretty = provider.replace(/_/g, ' ').replace(/\b\w/g, function (c) { return c.toUpperCase(); });
            titleEl.textContent = pretty + ' — All recent activity';
        }
        renderActivityModalPage();
        modal.hidden = false;
        document.body.style.overflow = 'hidden';
    }
    function closeActivityModal() {
        var modal = document.getElementById('convertybot-activity-modal');
        if (!modal) return;
        modal.hidden = true;
        document.body.style.overflow = '';
    }

    // Delegate: open / close / pagination clicks.
    document.addEventListener('click', function (ev) {
        var openBtn = ev.target.closest('[data-view-all-activity]');
        if (openBtn) {
            ev.preventDefault();
            var footer = openBtn.closest('[data-activity-footer]');
            var provider = footer && footer.getAttribute('data-provider');
            if (provider) openActivityModal(provider);
            return;
        }
        if (ev.target.closest('[data-activity-close]')) {
            ev.preventDefault();
            closeActivityModal();
            return;
        }
        if (ev.target.closest('[data-activity-prev]')) {
            ev.preventDefault();
            modalState.page--;
            renderActivityModalPage();
            return;
        }
        if (ev.target.closest('[data-activity-next]')) {
            ev.preventDefault();
            modalState.page++;
            renderActivityModalPage();
        }
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') closeActivityModal();
        var modal = document.getElementById('convertybot-activity-modal');
        if (!modal || modal.hidden) return;
        if (ev.key === 'ArrowLeft')  { modalState.page--; renderActivityModalPage(); }
        if (ev.key === 'ArrowRight') { modalState.page++; renderActivityModalPage(); }
    });

    function escapeHtml(s) {
        return String(s == null ? '' : s)
            .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    // ----- Sample-payloads drawer --------------------------------------------
    var samplesCache = null;
    function openSamplesDrawer() {
        var drawer = $('#convertybot-samples-drawer');
        var listEl = $('[data-samples-list]', drawer);
        drawer.hidden = false;
        if (samplesCache) { renderSamples(listEl, samplesCache); return; }
        listEl.innerHTML = '<em>Loading…</em>';
        ajax('convertybot_integration_samples').then(function (resp) {
            // v2.3.1 — PHP now always wraps as { samples: {...} } after the
            // backend-envelope fix. Fall back to legacy shapes just in case.
            var data = null;
            if (resp && resp.success && resp.data) {
                data = resp.data.samples || resp.data.payloads || resp.data;
            }
            samplesCache = data;
            renderSamples(listEl, data);
        }).catch(function () {
            listEl.innerHTML = '<div class="convertybot-samples-empty">Failed to reach the server. Please try again.</div>';
        });
    }
    function renderSamples(listEl, data) {
        if (!data || typeof data !== 'object') {
            listEl.innerHTML = '<div class="convertybot-samples-empty">No samples available yet. This usually means the backend catalogue hasn\'t been deployed — contact support.</div>';
            return;
        }
        var entries = Object.keys(data).filter(function (k) { return data[k] && data[k].payload; });
        if (!entries.length) {
            listEl.innerHTML = '<div class="convertybot-samples-empty">No samples available yet. This usually means the backend catalogue hasn\'t been deployed — contact support.</div>';
            return;
        }
        listEl.innerHTML = entries.map(function (event) {
            var s = data[event];
            var sentTo = (s.sentTo || []).map(function (p) {
                return '<code style="background:#eef2ff;color:#3730a3;padding:1px 6px;border-radius:4px;font-size:11px;margin-right:4px;">' + escapeHtml(p) + '</code>';
            }).join('');
            return '<details>' +
                '<summary><strong>' + escapeHtml(event) + '</strong> — <span style="color:#6b7280;font-weight:400">' + escapeHtml(s.description || '') + '</span></summary>' +
                '<p style="font-size:12px;color:#6b7280;margin:8px 0 4px 0;">Sent to: ' + sentTo + '</p>' +
                '<pre>' + escapeHtml(JSON.stringify(s.payload, null, 2)) + '</pre>' +
            '</details>';
        }).join('');
    }
    document.addEventListener('click', function (ev) {
        if (ev.target.closest('[data-samples-close]')) {
            $('#convertybot-samples-drawer').hidden = true;
        }
    });
    document.addEventListener('keydown', function (ev) {
        if (ev.key === 'Escape') {
            var drawer = $('#convertybot-samples-drawer');
            if (drawer && !drawer.hidden) drawer.hidden = true;
        }
    });

    // After the initial card render, reveal activity panels for connected providers.
    function revealActivityForConnected() {
        $$('.cb2-int-card').forEach(function (card) {
            var pill = $('[data-status-pill]', card);
            if (pill && pill.classList.contains('is-connected')) {
                loadActivity(card, card.getAttribute('data-provider'));
            }
        });
    }

    var _origRefresh = refreshList;
    refreshList = function () {
        return _origRefresh().then(revealActivityForConnected);
    };

    // Initial load.
    refreshList();
})();
</script>
