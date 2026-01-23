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
    <!-- Modern Chat Button - Hidden initially if auto_open is enabled -->
    <div id="convertybot-chat-button" class="convertybot-chat-button<?php echo $auto_open ? ' convertybot-hidden' : ''; ?>" <?php echo $auto_open ? 'style="display: none !important; visibility: hidden !important; opacity: 0 !important; width: 0 !important; height: 0 !important;"' : ''; ?>>
        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
            <path d="m3 21 1.9-5.7a8.5 8.5 0 1 1 3.8 3.8z"/>
        </svg>
        <span class="chat-button-text"><?php echo esc_html(stripslashes($options['button_text'] ?? esc_html__('Chat with AI', 'convertybot'))); ?></span>
        <span class="convertybot-badge" style="display: none;">0</span>
    </div>

    <!-- Chat Window - Shown initially if auto_open is enabled -->
    <div id="convertybot-chat-window" class="convertybot-chat-window<?php echo $auto_open ? ' convertybot-visible' : ''; ?>" style="display: <?php echo $auto_open ? 'flex' : 'none'; ?>;">
        <!-- Header -->
        <div class="convertybot-chat-header">
            <div class="convertybot-header-info">
                <div class="convertybot-avatar">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="12" cy="12" r="10" fill="white" opacity="0.2"/>
                        <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="white"/>
                    </svg>
                </div>
                <div class="convertybot-header-text">
                    <h4><?php echo esc_html(stripslashes($options['chatbot_name'] ?? 'AI Assistant')); ?></h4>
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
                <div class="message-avatar">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none">
                        <circle cx="12" cy="12" r="10" fill="currentColor" opacity="0.2"/>
                        <path d="M12 2C6.48 2 2 6.48 2 12C2 17.52 6.48 22 12 22C17.52 22 22 17.52 22 12C22 6.48 17.52 2 12 2ZM12 6C13.66 6 15 7.34 15 9C15 10.66 13.66 12 12 12C10.34 12 9 10.66 9 9C9 7.34 10.34 6 12 6ZM12 20C9.33 20 6.99 18.78 5.45 16.88C5.49 14.44 9.55 13.1 12 13.1C14.44 13.1 18.51 14.44 18.55 16.88C17.01 18.78 14.67 20 12 20Z" fill="currentColor"/>
                    </svg>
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
    </div>
</div>

<!-- Products Modal -->
<div id="convertybot-products-modal" class="ai-products-modal" style="display: none;" onclick="ConvertyBotChat.closeProductsModal()">
    <div class="modal-content" onclick="event.stopPropagation()">
        <div class="modal-header">
            <h3><?php echo esc_html__('Tous les produits recommandés', 'convertybot'); ?></h3>
            <button class="modal-close" onclick="ConvertyBotChat.closeProductsModal()" aria-label="<?php esc_attr_e('Fermer', 'convertybot'); ?>">&times;</button>
        </div>
        <div class="modal-body">
            <div class="products-grid" id="modal-products-grid">
                <!-- Products will be inserted here -->
            </div>
        </div>
    </div>
</div>

<?php /* Theme color CSS variables are now loaded via wp_add_inline_style() in class-frontend.php */ ?>