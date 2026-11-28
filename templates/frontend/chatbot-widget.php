<?php
/**
 * Chatbot Widget Template
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
$auto_open = !empty($options['auto_open']);
?>

<!-- ConvertyBot Widget -->
<div id="convertybot-widget" class="convertybot-widget" style="display: none;"<?php echo $auto_open ? ' data-chat-open="true"' : ''; ?>>
    <!-- Proactive Notification Card (hidden by default, shown by proactive-engagement.js) -->
    <div id="convertybot-teaser-bubble" role="status" aria-live="polite" aria-atomic="true">
        <button class="convertybot-teaser-close" aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round"><line x1="18" y1="6" x2="6" y2="18"/><line x1="6" y1="6" x2="18" y2="18"/></svg>
        </button>
        <div class="teaser-bubble-avatar">
            <svg width="22" height="22" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="12" cy="12" r="10" fill="white" opacity="0.2"/>
                <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="white"/>
            </svg>
            <span class="teaser-online-dot"></span>
        </div>
        <div class="teaser-bubble-body">
            <span class="teaser-bubble-name"><?php echo esc_html(stripslashes($options['chatbot_name'] ?? 'AI Assistant')); ?></span>
            <p class="teaser-bubble-text"></p>
        </div>
        <div class="teaser-bubble-reply">
            <span class="teaser-reply-text"><?php esc_html_e('Reply', 'convertybot'); ?></span>
            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="5" y1="12" x2="19" y2="12"/><polyline points="12 5 19 12 12 19"/></svg>
        </div>
    </div>

    <!-- Exit Intent Overlay (hidden by default) -->
    <div id="convertybot-exit-overlay" role="dialog" aria-modal="true" aria-labelledby="convertybot-exit-overlay-title" aria-describedby="convertybot-exit-overlay-desc" aria-hidden="true">
        <div class="exit-overlay-card">
            <div class="exit-overlay-icon" aria-hidden="true">👋</div>
            <h3 class="exit-overlay-title" id="convertybot-exit-overlay-title"><?php esc_html_e('Wait! Before you go...', 'convertybot'); ?></h3>
            <p class="exit-overlay-text" id="convertybot-exit-overlay-desc"><?php esc_html_e('Can I help you find something?', 'convertybot'); ?></p>
            <button class="exit-overlay-chat-btn">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m3 21 1.9-5.7a8.5 8.5 0 1 1 3.8 3.8z"/></svg>
                <?php esc_html_e('Chat with us', 'convertybot'); ?>
            </button>
            <button class="exit-overlay-close"><?php esc_html_e('No thanks, I\'ll keep browsing', 'convertybot'); ?></button>
        </div>
    </div>
    <!-- Modern Chat Button - Hidden initially if auto_open is enabled -->
    <div id="convertybot-chat-button" class="convertybot-chat-button<?php echo $auto_open ? ' convertybot-hidden' : ''; ?>" <?php echo $auto_open ? 'style="display: none !important; visibility: hidden !important; opacity: 0 !important; width: 0 !important; height: 0 !important;"' : ''; ?>>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
            <path d="m3 21 1.9-5.7a8.5 8.5 0 1 1 3.8 3.8z"/>
        </svg>
        <span class="chat-button-text"><?php echo esc_html(stripslashes($options['button_text'] ?? esc_html__('Chat with AI', 'convertybot'))); ?></span>
        <span class="convertybot-badge" style="display: none;">0</span>
    </div>

    <!-- Chat Window - Shown initially if auto_open is enabled -->
    <div id="convertybot-chat-window" class="convertybot-chat-window<?php echo $auto_open ? ' convertybot-visible' : ''; ?>" style="display: <?php echo $auto_open ? 'flex' : 'none'; ?>;">
        <!-- Header -->
        <?php
        // v2.3.3 — read custom-branding URLs set by the merchant via the
        // Configuration → Appearance tab's media pickers. Gated by plan
        // (see ConvertyBot_Frontend::get_custom_branding_url) — empty
        // string for shops whose plan doesn't include custom_branding.
        $cb_custom_avatar = '';
        $cb_custom_logo   = '';
        $_cb_frontend = (class_exists('ConvertyBot_Frontend')) ? ConvertyBot_Frontend::get_instance() : null;
        if ($_cb_frontend && method_exists($_cb_frontend, 'get_custom_branding_url_public')) {
            $cb_custom_avatar = $_cb_frontend->get_custom_branding_url_public('avatar');
            $cb_custom_logo   = $_cb_frontend->get_custom_branding_url_public('logo');
        } else {
            // Fallback: read directly from options (will be gated by JS).
            $_opt = get_option('convertybot_options', array());
            $cb_custom_avatar = isset($_opt['custom_avatar_url']) ? (string) $_opt['custom_avatar_url'] : '';
            $cb_custom_logo   = isset($_opt['custom_logo_url'])   ? (string) $_opt['custom_logo_url']   : '';
        }
        ?>
        <div class="convertybot-chat-header">
            <div class="convertybot-header-info">
                <div class="convertybot-avatar" data-cb-avatar-slot>
                    <?php if ($cb_custom_avatar): ?>
                        <img src="<?php echo esc_url($cb_custom_avatar); ?>" alt="" class="convertybot-avatar-img">
                    <?php else: ?>
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <circle cx="12" cy="12" r="10" fill="white" opacity="0.2"/>
                            <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="white"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <div class="convertybot-header-text">
                    <?php if ($cb_custom_logo): ?>
                        <img src="<?php echo esc_url($cb_custom_logo); ?>" alt="<?php echo esc_attr($options['chatbot_name'] ?? 'AI Assistant'); ?>" class="convertybot-brand-logo">
                    <?php else: ?>
                        <h4><?php echo esc_html(stripslashes($options['chatbot_name'] ?? 'AI Assistant')); ?></h4>
                    <?php endif; ?>
                    <span class="convertybot-status">
                        <span class="status-indicator online"></span>
                        <?php esc_html_e('Online', 'convertybot'); ?>
                    </span>
                </div>
            </div>
            <div class="convertybot-header-actions">
                <button class="convertybot-minimize" title="<?php esc_attr_e('Minimize', 'convertybot'); ?>">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                        <path d="M4 8H12" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button>
                <!-- <button class="convertybot-close" title="<?php esc_attr_e('Close', 'convertybot'); ?>">
                    <svg width="16" height="16" viewBox="0 0 16 16" fill="none">
                        <path d="M4 4L12 12M4 12L12 4" stroke="currentColor" stroke-width="2" stroke-linecap="round"/>
                    </svg>
                </button> -->
            </div>
        </div>
        
        <!-- Messages Container -->
        <div class="convertybot-chat-messages" id="convertybot-chat-messages">
            <!-- Welcome Message -->
            <div class="convertybot-message bot">
                <div class="message-avatar" data-cb-avatar-slot="message">
                    <?php if ($cb_custom_avatar): ?>
                        <img src="<?php echo esc_url($cb_custom_avatar); ?>" alt="" class="convertybot-msg-avatar-img">
                    <?php else: ?>
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                            <circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/>
                            <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/>
                        </svg>
                    <?php endif; ?>
                </div>
                <div class="message-content">
                    <div class="message-bubble">
                        <?php echo wp_kses_post(stripslashes($options['welcome_message'] ?? esc_html__("Hi! I'm here to help you find the perfect products. How can I assist you today?", 'convertybot'))); ?>
                    </div>
                    <?php if (!empty($options['response_suggestions'])): ?>
                    <div class="message-suggestions">
                        <button class="suggestion-chip" data-message="Show me your best sellers">Best Sellers</button>
                        <button class="suggestion-chip" data-message="I need help finding a product">Help me find</button>
                        <button class="suggestion-chip" data-message="What are today's deals?">Today's Deals</button>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Typing Indicator -->
        <div class="convertybot-typing" id="convertybot-typing" style="display: none;">
            <div class="typing-indicator">
                <span></span>
                <span></span>
                <span></span>
            </div>
        </div>
        
        <!-- Product Carousel (Hidden by default) -->
        <div class="convertybot-products" id="convertybot-products" style="display: none;">
            <div class="products-carousel">
                <!-- Products will be inserted here dynamically -->
            </div>
            <div class="products-see-more" style="display: none;">
                <button class="see-more-products-btn" onclick="ConvertyBotChat.showAllProducts()">
                    <?php esc_html_e('See More Products', 'convertybot'); ?> <span class="arrow">→</span>
                </button>
            </div>
        </div>
        
        <!-- Input Area -->
        <div class="convertybot-chat-input">
            <form id="convertybot-chat-form">
                <textarea
                    id="convertybot-message-input"
                    placeholder="<?php esc_attr_e('Type your message...', 'convertybot'); ?>"
                    autocomplete="off"
                    maxlength="500"
                    rows="1"
                ></textarea>
                <button type="submit" title="<?php esc_attr_e('Send', 'convertybot'); ?>">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="currentColor" stroke="none">
                        <path d="M2.01 21L23 12 2.01 3 2 10l15 2-15 2z"/>
                    </svg>
                </button>
            </form>
        </div>

        <?php
        // v2.3.2 — server-side render gate. $cb_show_branding is computed in
        // ConvertyBot_Frontend::render_chatbot() from the cached plan
        // snapshot (see should_show_convertybot_branding). Omitting the HTML
        // entirely for paid plans prevents a badge flash before JS could
        // hide it and guarantees it's never visible to their customers.
        $cb_show_branding = isset($cb_show_branding) ? (bool) $cb_show_branding : true;
        if ($cb_show_branding):
        ?>
        <div class="convertybot-branding" data-cb-branding>
            <?php esc_html_e('Powered by', 'convertybot'); ?>
            <a href="https://convertybot.com" target="_blank" rel="noopener noreferrer">ConvertyBot</a>
        </div>
        <?php endif; ?>
    </div>
</div>

<!-- Products Modal -->
<div id="convertybot-products-modal" class="ai-products-modal" style="display: none;" onclick="ConvertyBotChat.closeProductsModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3><?php echo esc_html__('All recommended products', 'convertybot'); ?></h3>
            <button class="modal-close" onclick="ConvertyBotChat.closeProductsModal()" aria-label="<?php esc_attr_e('Close', 'convertybot'); ?>">&times;</button>
        </div>
        <div class="modal-body">
            <div class="products-grid" id="modal-products-grid">
                <!-- Products will be inserted here -->
            </div>
        </div>
    </div>
</div>

<?php /* Theme color CSS variables are now loaded via wp_add_inline_style() in class-frontend.php */ ?>