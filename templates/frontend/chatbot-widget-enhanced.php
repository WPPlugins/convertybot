<?php
/**
 * Enhanced Chatbot Widget Template
 * Features: Progressive Web App capabilities, Advanced accessibility,
 * Modern responsive design, Real-time features, Advanced interactions
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

// Get plugin options
$options = $this->options;
$header_text = stripslashes($options['header_text'] ?? esc_html__('Hello! How can I help you find the perfect product today?', 'convertybot'));
$button_text = stripslashes($options['button_text'] ?? esc_html__('Chat with AI Assistant', 'convertybot'));
$welcome_message = stripslashes($options['welcome_message'] ?? $header_text);
$bot_name = stripslashes($options['bot_name'] ?? esc_html__('ConvertyBot', 'convertybot'));
$enable_pwa = $options['enable_pwa'] ?? false;
$theme = $options['default_theme'] ?? 'auto';

// Get current user and page info
$current_user = wp_get_current_user();
$user_email = $current_user->user_email ?? '';
$user_name = $current_user->display_name ?? '';
$current_page = [
    'url' => get_permalink(),
    'title' => get_the_title(),
    'type' => is_product() ? 'product' : (is_shop() ? 'shop' : 'other'),
    'product_id' => is_product() ? get_the_ID() : null
];
?>

<div id="convertybot" class="ai-chatbot-widget" data-theme="<?php echo esc_attr($theme); ?>" style="display: none;" role="region" aria-label="<?php esc_attr_e('AI Chat Assistant', 'convertybot'); ?>">
    
    <!-- Chat Toggle Button -->
    <button 
        class="chatbot-toggle" 
        id="chatbot-toggle" 
        type="button"
        aria-label="<?php echo esc_attr__('Toggle chat window', 'convertybot'); ?>"
        aria-expanded="false"
        aria-controls="chatbot-window"
        aria-describedby="chat-status"
    >
        <div class="toggle-icon" aria-hidden="true">
            <svg class="chat-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M21 15C21 15.5304 20.7893 16.0391 20.4142 16.4142C20.0391 16.7893 19.5304 17 19 17H7L3 21V5C3 4.46957 3.21071 3.96086 3.58579 3.58579C3.96086 3.21071 4.46957 3 5 3H19C19.5304 3 20.0391 3.21071 20.4142 3.58579C20.7893 3.96086 21 4.46957 21 5V15Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M9 9H15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M9 13H15" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
            <svg class="close-icon" width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                <path d="M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
            </svg>
        </div>
        
        <!-- Notification Badge -->
        <div class="notification-badge" id="notification-badge" style="display: none;" aria-live="polite" aria-atomic="true">
            <span class="badge-count">0</span>
            <span class="sr-only"><?php esc_html_e('unread messages', 'convertybot'); ?></span>
        </div>
        
        <!-- Status indicator for screen readers -->
        <div id="chat-status" class="sr-only" aria-live="polite" aria-atomic="true">
            <?php esc_html_e('Chat is closed', 'convertybot'); ?>
        </div>
    </button>
    
    <!-- Chat Window -->
    <div 
        class="chatbot-window" 
        id="chatbot-window" 
        role="dialog" 
        aria-modal="false"
        aria-labelledby="chatbot-title"
        aria-describedby="chatbot-description"
        tabindex="-1"
    >
        <!-- Chat Header -->
        <header class="chatbot-header">
            <div class="header-content">
                <div class="bot-avatar" aria-hidden="true">
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2C13.1046 2 14 2.89543 14 4C14 5.10457 13.1046 6 12 6C10.8954 6 10 5.10457 10 4C10 2.89543 10.8954 2 12 2Z" fill="currentColor"/>
                        <path d="M21 9V7C21 6.44772 20.5523 6 20 6H4C3.44772 6 3 6.44772 3 7V9C3 9.55228 3.44772 10 4 10H20C20.5523 10 21 9.55228 21 9Z" fill="currentColor"/>
                        <path d="M20 12H4C3.44772 12 3 12.4477 3 13V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V13C21 12.4477 20.5523 12 20 12Z" fill="currentColor"/>
                        <circle cx="8" cy="16" r="1" fill="white"/>
                        <circle cx="16" cy="16" r="1" fill="white"/>
                    </svg>
                </div>
                <div class="header-info">
                    <h2 class="bot-name" id="chatbot-title"><?php echo esc_html($bot_name); ?></h2>
                    <div class="bot-status" id="bot-status">
                        <span class="status-indicator" aria-hidden="true"></span>
                        <span class="status-text"><?php esc_html_e('Connecting...', 'convertybot'); ?></span>
                    </div>
                </div>
            </div>
            <div class="header-actions">
                <button 
                    class="minimize-btn" 
                    id="minimize-chat" 
                    type="button"
                    aria-label="<?php esc_attr_e('Minimize chat', 'convertybot'); ?>"
                    title="<?php esc_attr_e('Minimize chat', 'convertybot'); ?>"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M6 12H18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
                
                <button 
                    class="theme-toggle" 
                    id="theme-toggle" 
                    type="button"
                    aria-label="<?php esc_attr_e('Toggle theme', 'convertybot'); ?>"
                    title="<?php esc_attr_e('Toggle dark/light theme', 'convertybot'); ?>"
                    style="display: none;"
                >
                    <svg class="sun-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <circle cx="12" cy="12" r="5" stroke="currentColor" stroke-width="2"/>
                        <path d="M12 1V3M12 21V23M4.22 4.22L5.64 5.64M18.36 18.36L19.78 19.78M1 12H3M21 12H23M4.22 19.78L5.64 18.36M18.36 5.64L19.78 4.22" stroke="currentColor" stroke-width="2"/>
                    </svg>
                    <svg class="moon-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79Z" stroke="currentColor" stroke-width="2"/>
                    </svg>
                </button>
                
                <button 
                    class="sound-toggle" 
                    id="sound-toggle" 
                    type="button"
                    aria-label="<?php esc_attr_e('Toggle sound', 'convertybot'); ?>"
                    title="<?php esc_attr_e('Toggle notification sounds', 'convertybot'); ?>"
                >
                    <svg class="sound-on-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M11 5L6 9H2V15H6L11 19V5Z" stroke="currentColor" stroke-width="2"/>
                        <path d="M19.07 4.93C20.9445 6.80528 21.9999 9.34836 21.9999 12S20.9445 17.1947 19.07 19.07M15.54 8.46C16.4774 9.39764 17.0039 10.6692 17.0039 12C17.0039 13.3308 16.4774 14.6024 15.54 15.54" stroke="currentColor" stroke-width="2"/>
                    </svg>
                    <svg class="sound-off-icon" width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M11 5L6 9H2V15H6L11 19V5Z" stroke="currentColor" stroke-width="2"/>
                        <path d="M23 9L17 15M17 9L23 15" stroke="currentColor" stroke-width="2"/>
                    </svg>
                </button>
                
                <button 
                    class="close-btn" 
                    id="close-chat" 
                    type="button"
                    aria-label="<?php esc_attr_e('Close chat', 'convertybot'); ?>"
                    title="<?php esc_attr_e('Close chat', 'convertybot'); ?>"
                >
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        <path d="M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    </svg>
                </button>
            </div>
        </header>
        
        <!-- Connection Status -->
        <div class="connection-status" id="connection-status" style="display: none;" role="status" aria-live="polite">
            <div class="status-message">
                <span class="status-icon">⚡</span>
                <span class="status-text"><?php esc_html_e('Reconnecting...', 'convertybot'); ?></span>
            </div>
        </div>
        
        <!-- Chat Messages Area -->
        <main 
            class="chatbot-messages" 
            id="chatbot-messages" 
            role="log" 
            aria-live="polite" 
            aria-label="<?php esc_attr_e('Chat messages', 'convertybot'); ?>"
            aria-describedby="chatbot-description"
        >
            <!-- Welcome Message -->
            <div class="welcome-message">
                <div class="message bot-message">
                    <div class="message-avatar" aria-hidden="true">
                        <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M12 2C13.1046 2 14 2.89543 14 4C14 5.10457 13.1046 6 12 6C10.8954 6 10 5.10457 10 4C10 2.89543 10.8954 2 12 2Z" fill="currentColor"/>
                            <path d="M21 9V7C21 6.44772 20.5523 6 20 6H4C3.44772 6 3 6.44772 3 7V9C3 9.55228 3.44772 10 4 10H20C20.5523 10 21 9.55228 21 9Z" fill="currentColor"/>
                            <path d="M20 12H4C3.44772 12 3 12.4477 3 13V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V13C21 12.4477 20.5523 12 20 12Z" fill="currentColor"/>
                            <circle cx="8" cy="16" r="1" fill="white"/>
                            <circle cx="16" cy="16" r="1" fill="white"/>
                        </svg>
                    </div>
                    <div class="message-content">
                        <div class="message-text">
                            <?php echo wp_kses_post($welcome_message); ?>
                            <?php if ($user_name): ?>
                                <?php /* translators: %s: User's display name */ ?>
                                <br><em><?php printf(esc_html__('Welcome back, %s!', 'convertybot'), esc_html($user_name)); ?></em>
                            <?php endif; ?>
                        </div>
                        <div class="message-time">
                            <?php echo esc_html(date_i18n(get_option('time_format'))); ?>
                        </div>
                    </div>
                </div>
            </div>
        </main>
        
        <!-- Hidden description for screen readers -->
        <div id="chatbot-description" class="sr-only">
            <?php esc_html_e('An AI-powered chat assistant to help you with product recommendations, questions, and support. Use the input field below to type your messages.', 'convertybot'); ?>
        </div>
        
        <!-- Typing Indicator -->
        <div class="typing-indicator" id="typing-indicator" style="display: none;" role="status" aria-live="polite">
            <div class="message bot-message">
                <div class="message-avatar" aria-hidden="true">
                    <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                        <path d="M12 2C13.1046 2 14 2.89543 14 4C14 5.10457 13.1046 6 12 6C10.8954 6 10 5.10457 10 4C10 2.89543 10.8954 2 12 2Z" fill="currentColor"/>
                        <path d="M21 9V7C21 6.44772 20.5523 6 20 6H4C3.44772 6 3 6.44772 3 7V9C3 9.55228 3.44772 10 4 10H20C20.5523 10 21 9.55228 21 9Z" fill="currentColor"/>
                        <path d="M20 12H4C3.44772 12 3 12.4477 3 13V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V13C21 12.4477 20.5523 12 20 12Z" fill="currentColor"/>
                        <circle cx="8" cy="16" r="1" fill="white"/>
                        <circle cx="16" cy="16" r="1" fill="white"/>
                    </svg>
                </div>
                <div class="message-content">
                    <div class="typing-dots" aria-label="<?php esc_attr_e('Assistant is typing', 'convertybot'); ?>">
                        <span></span>
                        <span></span>
                        <span></span>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- Multi-user Typing Indicator -->
        <div class="typing-users-indicator" id="typing-users-indicator" style="display: none;" role="status" aria-live="polite">
            <span class="typing-text"></span>
        </div>
        
        <!-- Chat Input Area -->
        <footer class="chatbot-input">
            <form id="chat-form" role="form" aria-label="<?php esc_attr_e('Send message form', 'convertybot'); ?>">
                <div class="input-container">
                    <label for="chat-message-input" class="sr-only">
                        <?php esc_html_e('Type your message', 'convertybot'); ?>
                    </label>
                    <textarea
                        id="chat-message-input"
                        class="message-input"
                        placeholder="<?php esc_attr_e('Type your message...', 'convertybot'); ?>"
                        rows="1"
                        aria-describedby="input-help"
                        aria-required="false"
                        maxlength="2000"
                        spellcheck="true"
                        autocomplete="off"
                        data-gramm="false"
                    ></textarea>
                    
                    <!-- Attachment Button (Future Feature) -->
                    <button 
                        id="attach-file-btn" 
                        class="attachment-button" 
                        type="button"
                        aria-label="<?php esc_attr_e('Attach file', 'convertybot'); ?>"
                        title="<?php esc_attr_e('Attach image or file', 'convertybot'); ?>"
                        style="display: none;"
                    >
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M21.44 11.05L12.25 20.24C11.1242 21.3658 9.59722 21.9983 8.005 21.9983C6.41278 21.9983 4.88583 21.3658 3.76 20.24C2.63417 19.1142 2.00166 17.5872 2.00166 15.995C2.00166 14.4028 2.63417 12.8758 3.76 11.75L12.33 3.18C13.1258 2.38422 14.1992 1.93718 15.3183 1.93718C16.4375 1.93718 17.5108 2.38422 18.3067 3.18C19.1025 3.97578 19.5495 5.04917 19.5495 6.16833C19.5495 7.28749 19.1025 8.36088 18.3067 9.15667L9.72333 17.74C9.32553 18.1378 8.78804 18.3616 8.225 18.3616C7.66196 18.3616 7.12447 18.1378 6.72667 17.74C6.32887 17.3422 6.10507 16.8047 6.10507 16.2417C6.10507 15.6786 6.32887 15.1411 6.72667 14.7433L14.83 6.64" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                    </button>
                    
                    <button 
                        id="send-message-btn" 
                        class="send-button" 
                        type="submit"
                        aria-label="<?php esc_attr_e('Send message', 'convertybot'); ?>"
                        title="<?php esc_attr_e('Send message (Enter)', 'convertybot'); ?>"
                        disabled
                    >
                        <svg class="send-icon" width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <path d="M22 2L11 13" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                            <path d="M22 2L15 22L11 13L2 9L22 2Z" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                        </svg>
                        <div class="loading-spinner" style="display: none;" aria-hidden="true">
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-dasharray="31.416" stroke-dashoffset="31.416">
                                    <animate attributeName="stroke-dasharray" dur="2s" values="0 31.416;15.708 15.708;0 31.416" repeatCount="indefinite"/>
                                    <animate attributeName="stroke-dashoffset" dur="2s" values="0;-15.708;-31.416" repeatCount="indefinite"/>
                                </circle>
                            </svg>
                        </div>
                    </button>
                </div>
                
                <!-- Input Help Text -->
                <div id="input-help" class="sr-only">
                    <?php esc_html_e('Press Enter to send, Shift+Enter for new line. Maximum 2000 characters.', 'convertybot'); ?>
                </div>
                
                <!-- Quick Actions -->
                <div class="quick-actions" id="quick-actions" style="display: none;" role="group" aria-label="<?php esc_attr_e('Quick action buttons', 'convertybot'); ?>">
                    <!-- Quick action buttons will be added dynamically -->
                </div>
                
                <!-- Character Counter -->
                <div class="input-meta">
                    <div class="character-counter" id="character-counter" aria-live="polite">
                        <span class="count">0</span>/2000
                    </div>
                    <div class="input-status" id="input-status" aria-live="polite"></div>
                </div>
            </form>
        </footer>
    </div>
    
    <!-- Product Showcase Area -->
    <aside 
        class="product-showcase" 
        id="product-showcase" 
        role="complementary"
        aria-labelledby="showcase-title"
        style="display: none;"
    >
        <header class="showcase-header">
            <h3 id="showcase-title"><?php esc_html_e('Recommended Products', 'convertybot'); ?></h3>
            <button
                class="close-showcase"
                id="close-showcase"
                type="button"
                aria-label="<?php esc_attr_e('Close product showcase', 'convertybot'); ?>"
            >
                <svg width="16" height="16" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                    <path d="M18 6L6 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                    <path d="M6 6L18 18" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/>
                </svg>
            </button>
        </header>
        <div class="showcase-content" id="showcase-content">
            <!-- Products will be added dynamically -->
        </div>
    </aside>
    
    <!-- Rating Modal -->
    <div 
        class="rating-modal" 
        id="rating-modal" 
        style="display: none;" 
        role="dialog" 
        aria-modal="true"
        aria-labelledby="rating-title"
        aria-describedby="rating-description"
    >
        <div class="modal-content">
            <header class="modal-header">
                <h3 id="rating-title"><?php esc_html_e('Rate your experience', 'convertybot'); ?></h3>
            </header>
            <div class="modal-body">
                <div id="rating-description" class="sr-only">
                    <?php esc_html_e('Please rate your chat experience from 1 to 5 stars and optionally provide feedback.', 'convertybot'); ?>
                </div>
                
                <div class="rating-stars" id="rating-stars" role="radiogroup" aria-labelledby="rating-title">
                    <?php for ($i = 1; $i <= 5; $i++): ?>
                    <?php /* translators: %1$d: star number, %2$s: plural suffix */ ?>
                    <button
                        class="star"
                        data-rating="<?php echo esc_attr(intval($i)); ?>"
                        role="radio"
                        aria-checked="false"
                        aria-label="<?php printf(esc_attr__('%1$d star%2$s', 'convertybot'), intval($i), $i > 1 ? 's' : ''); ?>"
                        tabindex="<?php echo esc_attr($i === 1 ? '0' : '-1'); ?>"
                    >★</button>
                    <?php endfor; ?>
                </div>
                
                <label for="rating-feedback" class="sr-only">
                    <?php esc_html_e('Additional feedback (optional)', 'convertybot'); ?>
                </label>
                <textarea
                    id="rating-feedback"
                    placeholder="<?php esc_attr_e('Tell us about your experience (optional)', 'convertybot'); ?>"
                    rows="3"
                    maxlength="1000"
                    aria-describedby="feedback-help"
                ></textarea>
                <div id="feedback-help" class="sr-only">
                    <?php esc_html_e('Optional feedback, maximum 1000 characters', 'convertybot'); ?>
                </div>
                
                <div class="modal-actions">
                    <button
                        class="button secondary"
                        id="skip-rating"
                        type="button"
                    ><?php esc_html_e('Skip', 'convertybot'); ?></button>
                    <button
                        class="button primary"
                        id="submit-rating"
                        type="button"
                    ><?php esc_html_e('Submit', 'convertybot'); ?></button>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Screen Reader Only Announcements -->
<div class="sr-only" aria-live="assertive" aria-atomic="true" id="sr-announcements"></div>

<!-- PWA Manifest Link -->
<?php if ($enable_pwa): ?>
<link rel="manifest" href="<?php echo esc_url(plugins_url('manifest.json', dirname(dirname(__FILE__)))); ?>">
<meta name="theme-color" content="#2563eb">
<meta name="apple-mobile-web-app-capable" content="yes">
<meta name="apple-mobile-web-app-status-bar-style" content="default">
<meta name="apple-mobile-web-app-title" content="<?php echo esc_attr($bot_name); ?>">
<link rel="apple-touch-icon" href="<?php echo esc_url(plugins_url('assets/icons/icon-192x192.png', dirname(dirname(__FILE__)))); ?>">
<?php endif; ?>

<!-- Hidden Templates for Dynamic Content -->
<script type="text/template" id="user-message-template">
    <div class="message user-message" data-message-id="{{messageId}}" data-status="{{status}}">
        <div class="message-content">
            <div class="message-text">{{message}}</div>
            <div class="message-time">
                {{time}}
                <span class="message-status {{status}}" aria-label="Message status: {{status}}"></span>
            </div>
        </div>
    </div>
</script>

<script type="text/template" id="bot-message-template">
    <div class="message bot-message" data-message-id="{{messageId}}">
        <div class="message-avatar" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <path d="M12 2C13.1046 2 14 2.89543 14 4C14 5.10457 13.1046 6 12 6C10.8954 6 10 5.10457 10 4C10 2.89543 10.8954 2 12 2Z" fill="currentColor"/>
                <path d="M21 9V7C21 6.44772 20.5523 6 20 6H4C3.44772 6 3 6.44772 3 7V9C3 9.55228 3.44772 10 4 10H20C20.5523 10 21 9.55228 21 9Z" fill="currentColor"/>
                <path d="M20 12H4C3.44772 12 3 12.4477 3 13V18C3 19.1046 3.89543 20 5 20H19C20.1046 20 21 19.1046 21 18V13C21 12.4477 20.5523 12 20 12Z" fill="currentColor"/>
                <circle cx="8" cy="16" r="1" fill="white"/>
                <circle cx="16" cy="16" r="1" fill="white"/>
            </svg>
        </div>
        <div class="message-content">
            <div class="message-text">{{{message}}}</div>
            <div class="message-time">{{time}}</div>
        </div>
    </div>
</script>

<script type="text/template" id="product-card-template">
    <article class="product-card" data-product-id="{{product_id}}" role="article" aria-labelledby="product-name-{{product_id}}">
        <div class="product-image">
            <img src="{{image_url}}" alt="{{name}}" loading="lazy" width="300" height="200">
        </div>
        <div class="product-info">
            <h4 id="product-name-{{product_id}}" class="product-name">{{name}}</h4>
            <div class="product-price" aria-label="Price: {{price}}">{{price}}</div>
            <div class="product-description">{{short_description}}</div>
            <div class="product-actions" role="group" aria-label="Product actions">
                <a 
                    href="{{permalink}}" 
                    class="button secondary" 
                    target="_blank"
                    rel="noopener"
                    aria-describedby="product-name-{{product_id}}"
                >
                    <?php esc_html_e('View Product', 'convertybot'); ?>
                    <span class="sr-only"><?php esc_html_e('(opens in new tab)', 'convertybot'); ?></span>
                </a>
                <button
                    class="button primary add-to-cart-btn"
                    data-product-id="{{product_id}}"
                    aria-describedby="product-name-{{product_id}}"
                >
                    <?php esc_html_e('Add to Cart', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </article>
</script>

<script type="text/template" id="product-inline-template">
    <article class="product-inline" data-product-id="{{product_id}}" role="article" aria-labelledby="inline-product-{{product_id}}">
        <div class="product-thumbnail">
            <img src="{{image_url}}" alt="{{name}}" width="56" height="56" loading="lazy">
        </div>
        <div class="product-details">
            <h5 id="inline-product-{{product_id}}" class="product-name">{{name}}</h5>
            <div class="product-price" aria-label="Price: {{price}}">{{price}}</div>
            <div class="product-actions">
                <a 
                    href="{{permalink}}" 
                    class="product-link" 
                    target="_blank"
                    rel="noopener"
                    aria-describedby="inline-product-{{product_id}}"
                >
                    <?php esc_html_e('View', 'convertybot'); ?>
                    <span class="sr-only"><?php esc_html_e('(opens in new tab)', 'convertybot'); ?></span>
                </a>
            </div>
        </div>
    </article>
</script>

<script type="text/template" id="coupon-template">
    <div class="coupon-card" data-coupon-code="{{code}}" role="article" aria-labelledby="coupon-title-{{code}}">
        <div class="coupon-header">
            <div class="coupon-icon" aria-hidden="true">🎫</div>
            <div class="coupon-info">
                <h4 id="coupon-title-{{code}}" class="coupon-title">{{title}}</h4>
                <div class="coupon-description">{{description}}</div>
            </div>
        </div>
        <div class="coupon-body">
            <div class="coupon-code-container">
                <code class="coupon-code" aria-label="Coupon code: {{code}}">{{code}}</code>
                <button 
                    class="copy-code-btn" 
                    data-code="{{code}}"
                    type="button"
                    aria-label="<?php esc_attr_e('Copy coupon code', 'convertybot'); ?> {{code}}"
                    title="<?php esc_attr_e('Copy to clipboard', 'convertybot'); ?>"
                >
                    📋
                </button>
            </div>
            <div class="coupon-discount" aria-label="Discount: {{discount}}">{{discount}}</div>
            <div class="coupon-expiry" aria-label="Expires: {{expiry}}">
                <span class="expiry-text"><?php esc_html_e('Expires:', 'convertybot'); ?></span> {{expiry}}
            </div>
        </div>
        <div class="coupon-actions">
            <button
                class="button primary apply-coupon-btn"
                data-code="{{code}}"
                type="button"
                aria-describedby="coupon-title-{{code}}"
            >
                <?php esc_html_e('Apply Coupon', 'convertybot'); ?>
            </button>
        </div>
    </div>
</script>

<script type="text/template" id="quick-action-template">
    <button 
        class="quick-action-btn" 
        data-action="{{action}}"
        type="button"
        aria-label="{{ariaLabel}}"
    >
        {{#if icon}}<span class="action-icon" aria-hidden="true">{{icon}}</span>{{/if}}
        <span class="action-text">{{text}}</span>
    </button>
</script>

<script type="text/template" id="error-message-template">
    <div class="message bot-message error-message" role="alert" aria-live="assertive">
        <div class="message-avatar" aria-hidden="true">
            <svg width="20" height="20" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg">
                <circle cx="12" cy="12" r="10" stroke="currentColor" stroke-width="2"/>
                <path d="M15 9L9 15M9 9L15 15" stroke="currentColor" stroke-width="2"/>
            </svg>
        </div>
        <div class="message-content">
            <div class="message-text">{{message}}</div>
            <div class="message-time">{{time}}</div>
        </div>
    </div>
</script>

<!-- Enhanced Product Card Template -->
<script type="text/template" id="product-card-enhanced-template">
    <div class="product-card-enhanced" data-product-id="{{product_id}}">
        <div class="product-image">
            <img src="{{image_url}}" alt="{{name}}" loading="lazy">
        </div>
        <div class="product-info">
            <h4 class="product-name">{{name}}</h4>
            <div class="product-price">{{{price_html}}}</div>
            <div class="product-rating">
                <span class="stars">{{{rating_html}}}</span>
                <span class="review-count">({{review_count}} reviews)</span>
            </div>
            <div class="product-description">{{short_description}}</div>
            <div class="product-categories">{{categories}}</div>
            <div class="product-actions">
                <a href="{{permalink}}" class="button secondary">
                    <?php esc_html_e('View Product', 'convertybot'); ?>
                </a>
                <button class="button primary add-to-cart-btn" data-product-id="{{product_id}}">
                    <?php esc_html_e('Add to Cart', 'convertybot'); ?>
                </button>
            </div>
        </div>
    </div>
</script>

<!-- Enhanced Inline Product Card Template -->
<script type="text/template" id="product-card-enhanced-inline-template">
    <div class="product-card-enhanced-inline" data-product-id="{{product_id}}">
        <div class="product-image-inline">
            <img src="{{image_url}}" alt="{{name}}" loading="lazy" width="70" height="70">
            {{#badge}}
            <span class="product-badge">{{badge}}</span>
            {{/badge}}
        </div>
        <div class="product-info-inline">
            <h4 class="product-name">{{name}}</h4>
            <div class="product-price">{{{price_html}}}</div>
            <div class="product-rating">
                <span class="stars">{{{rating_html}}}</span>
                <span class="review-count">({{review_count}})</span>
            </div>
            <div class="product-availability {{#in_stock}}in-stock{{/in_stock}}{{^in_stock}}out-stock{{/in_stock}}">
                {{availability_text}}
            </div>
            <div class="product-actions-inline">
                <a href="{{permalink}}" class="btn-view">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path>
                        <circle cx="12" cy="12" r="3"></circle>
                    </svg>
                    View
                </a>
                <button class="btn-cart" data-product-id="{{product_id}}">
                    <svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="9" cy="21" r="1"></circle>
                        <circle cx="20" cy="21" r="1"></circle>
                        <path d="m1 1 4 4 2.68 13.39a2 2 0 0 0 2 1.61h9.72a2 2 0 0 0 2-1.61L23 6H6"></path>
                    </svg>
                    Add
                </button>
            </div>
        </div>
    </div>
</script>

<!-- Modern Product Card Template (for enhanced display) -->
<script type="text/template" id="modern-product-card-template">
    <div class="product-card-modern" data-product-id="{{product_id}}">
        <div class="product-image">
            <img src="{{image_url}}" alt="{{name}}" loading="lazy">
            {{#badge}}
            <span class="product-badge">{{badge}}</span>
            {{/badge}}
            {{#discount_percentage}}
            <span class="discount-badge">{{discount_percentage}}% OFF</span>
            {{/discount_percentage}}
        </div>
        <div class="product-info">
            <h4 class="product-name">{{name}}</h4>
            <div class="product-price">{{{price_html}}}</div>
            {{#rating_html}}
            <div class="product-rating">
                <span class="stars">{{{rating_html}}}</span>
                <span class="review-count">({{review_count}} reviews)</span>
            </div>
            {{/rating_html}}
            <div class="product-availability {{#in_stock}}in-stock{{/in_stock}}{{^in_stock}}out-stock{{/in_stock}}">
                {{availability_text}}
            </div>
        </div>
        <div class="product-actions">
            <a href="{{permalink}}" class="btn-view-modern">View Product</a>
            <button class="btn-add-cart-modern" data-product-id="{{product_id}}" {{^in_stock}}disabled{{/in_stock}}>
                {{#in_stock}}Add to Cart{{/in_stock}}{{^in_stock}}Out of Stock{{/in_stock}}
            </button>
        </div>
    </div>
</script>

<!-- Showcase Product Card Template (for product grids) -->
<script type="text/template" id="showcase-product-card-template">
    <div class="product-showcase-card" data-product-id="{{product_id}}">
        <div class="showcase-image">
            <img src="{{image_url}}" alt="{{name}}" loading="lazy">
            {{#badge}}
            <div class="showcase-badge">{{badge}}</div>
            {{/badge}}
        </div>
        <div class="showcase-info">
            <h5 class="showcase-name">{{name}}</h5>
            <div class="showcase-price">{{{price_html}}}</div>
            {{#rating_html}}
            <div class="showcase-rating">{{{rating_html}}}</div>
            {{/rating_html}}
        </div>
        <div class="showcase-actions">
            <a href="{{permalink}}" class="showcase-view" target="_blank">View</a>
            <button class="showcase-cart" data-product-id="{{product_id}}" {{^in_stock}}disabled{{/in_stock}}>Cart</button>
        </div>
    </div>
</script>

<!-- Accessibility: Skip Links -->
<div class="skip-links" style="position: absolute; left: -10000px; width: 1px; height: 1px; overflow: hidden;">
    <a href="#chat-message-input" class="skip-link">
        <?php esc_html_e('Skip to chat input', 'convertybot'); ?>
    </a>
</div>

<!-- Accessibility styles loaded via wp_enqueue_style('convertybot-frontend-widget-a11y') -->

<?php
// Add structured data for SEO
$structured_data = [
    "@context" => "https://schema.org",
    "@type" => "SoftwareApplication",
    "name" => $bot_name,
    "applicationCategory" => "BusinessApplication",
    "operatingSystem" => "Web",
    "description" => esc_html__('AI-powered chat assistant for customer support and product recommendations', 'convertybot'),
    "url" => home_url(),
    "provider" => [
        "@type" => "Organization",
        "name" => get_bloginfo('name')
    ]
];
?>
<script type="application/ld+json">
<?php
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safely encoded JSON for structured data
echo wp_json_encode($structured_data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
?>
</script>