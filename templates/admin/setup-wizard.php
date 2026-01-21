<?php
/**
 * Setup Wizard Template
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
$current_step = isset($_GET['step']) ? intval($_GET['step']) : 1;
?>

<div class="wrap convertybot-setup">
    <h1><?php esc_html_e('ConvertyBot Setup Wizard', 'convertybot'); ?></h1>
    
    <div class="setup-wizard-container">
        <div class="setup-progress">
            <div class="step <?php echo esc_attr($current_step >= 1 ? 'active' : ''); ?>" data-step="1">
                <span class="step-number">1</span>
                <span class="step-title"><?php esc_html_e('Welcome', 'convertybot'); ?></span>
            </div>
            <div class="step <?php echo esc_attr($current_step >= 2 ? 'active' : ''); ?>" data-step="2">
                <span class="step-number">2</span>
                <span class="step-title"><?php esc_html_e('Design Settings', 'convertybot'); ?></span>
            </div>
            <div class="step <?php echo esc_attr($current_step >= 3 ? 'active' : ''); ?>" data-step="3">
                <span class="step-number">3</span>
                <span class="step-title"><?php esc_html_e('Product Export', 'convertybot'); ?></span>
            </div>
            <div class="step <?php echo esc_attr($current_step >= 4 ? 'active' : ''); ?>" data-step="4">
                <span class="step-number">4</span>
                <span class="step-title"><?php esc_html_e('Complete', 'convertybot'); ?></span>
            </div>
        </div>
        
        <div class="setup-content">
            <?php if ($current_step === 1): ?>
                <div class="setup-step step-welcome">
                    <h2><?php esc_html_e('Welcome to ConvertyBot!', 'convertybot'); ?></h2>
                    <p><?php esc_html_e('This wizard will help you set up your AI-powered sales assistant chatbot in just a few simple steps.', 'convertybot'); ?></p>
                    
                    <div class="features-grid">
                        <div class="feature-item">
                            <div class="feature-icon">🤖</div>
                            <h3><?php esc_html_e('AI-Powered Assistance', 'convertybot'); ?></h3>
                            <p><?php esc_html_e('Advanced AI that understands your products and helps customers find what they need.', 'convertybot'); ?></p>
                        </div>
                        <div class="feature-item">
                            <div class="feature-icon">💰</div>
                            <h3><?php esc_html_e('Dynamic Coupons', 'convertybot'); ?></h3>
                            <p><?php esc_html_e('Generate personalized discount codes based on customer engagement and interest.', 'convertybot'); ?></p>
                        </div>
                        <div class="feature-item">
                            <div class="feature-icon">📊</div>
                            <h3><?php esc_html_e('Analytics & Insights', 'convertybot'); ?></h3>
                            <p><?php esc_html_e('Track performance, conversions, and customer interactions with detailed analytics.', 'convertybot'); ?></p>
                        </div>
                        <div class="feature-item">
                            <div class="feature-icon">🎨</div>
                            <h3><?php esc_html_e('Customizable Design', 'convertybot'); ?></h3>
                            <p><?php esc_html_e('Match your brand with customizable colors, texts, and styling options.', 'convertybot'); ?></p>
                        </div>
                    </div>
                    
                    <div class="requirements-check">
                        <h3><?php esc_html_e('Requirements Check', 'convertybot'); ?></h3>
                        <ul class="requirements-list">
                            <li class="<?php echo class_exists('WooCommerce') ? 'check-pass' : 'check-fail'; ?>">
                                <?php if (class_exists('WooCommerce')): ?>
                                    <span class="dashicons dashicons-yes"></span>
                                    <?php esc_html_e('WooCommerce is active', 'convertybot'); ?>
                                <?php else: ?>
                                    <span class="dashicons dashicons-no"></span>
                                    <?php esc_html_e('WooCommerce is required but not active', 'convertybot'); ?>
                                <?php endif; ?>
                            </li>
                            <li class="<?php echo version_compare(PHP_VERSION, '7.4', '>=') ? 'check-pass' : 'check-fail'; ?>">
                                <?php if (version_compare(PHP_VERSION, '7.4', '>=')): ?>
                                    <span class="dashicons dashicons-yes"></span>
                                    <?php /* translators: %s: current PHP version number */ printf(esc_html__('PHP %s (required: 7.4+)', 'convertybot'), esc_html(PHP_VERSION)); ?>
                                <?php else: ?>
                                    <span class="dashicons dashicons-no"></span>
                                    <?php /* translators: %s: current PHP version number */ printf(esc_html__('PHP %s - Please upgrade to 7.4+', 'convertybot'), esc_html(PHP_VERSION)); ?>
                                <?php endif; ?>
                            </li>
                        </ul>
                    </div>
                    
                    <div class="setup-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-setup&step=2')); ?>" class="button button-primary button-large">
                            <?php esc_html_e('Get Started', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            
            <?php elseif ($current_step === 2): ?>
                <div class="setup-step step-design">
                    <h2><?php esc_html_e('Design Settings', 'convertybot'); ?></h2>
                    <p><?php esc_html_e('Customize the appearance of your chatbot to match your brand.', 'convertybot'); ?></p>

                    <div class="design-settings-container">
                        <div class="settings-form">
                            <form id="setup-design-form">
                                <table class="form-table">
                                    <tr>
                                        <th scope="row">
                                            <label for="background_color"><?php esc_html_e('Background Color', 'convertybot'); ?></label>
                                        </th>
                                        <td>
                                            <input type="color" id="background_color" name="background_color" value="<?php echo esc_attr($options['background_color'] ?? '#ffffff'); ?>">
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="secondary_color"><?php esc_html_e('Primary Color (Gradient Start)', 'convertybot'); ?></label>
                                            <p class="description"><?php esc_html_e('Main color for buttons, headers, and messages', 'convertybot'); ?></p>
                                        </th>
                                        <td>
                                            <input type="color" id="secondary_color" name="secondary_color" value="<?php echo esc_attr($options['secondary_color'] ?? '#040404'); ?>">
                                            <p class="description"><?php esc_html_e('Default: Dark (#040404)', 'convertybot'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="accent_color"><?php esc_html_e('Accent Color (Gradient End)', 'convertybot'); ?></label>
                                            <p class="description"><?php esc_html_e('Creates gradient effect with primary color', 'convertybot'); ?></p>
                                        </th>
                                        <td>
                                            <input type="color" id="accent_color" name="accent_color" value="<?php echo esc_attr($options['accent_color'] ?? '#2a2a2a'); ?>">
                                            <p class="description"><?php esc_html_e('Default: Dark Gray (#2a2a2a)', 'convertybot'); ?></p>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="header_text"><?php esc_html_e('Welcome Message', 'convertybot'); ?></label>
                                        </th>
                                        <td>
                                            <textarea id="header_text" name="header_text" rows="3" class="large-text"><?php echo esc_textarea(stripslashes($options['header_text'] ?? __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></textarea>
                                        </td>
                                    </tr>
                                    <tr>
                                        <th scope="row">
                                            <label for="button_text"><?php esc_html_e('Button Text', 'convertybot'); ?></label>
                                        </th>
                                        <td>
                                            <input type="text" id="button_text" name="button_text" value="<?php echo esc_attr(stripslashes($options['button_text'] ?? __('Chat with AI Assistant', 'convertybot'))); ?>" class="regular-text">
                                        </td>
                                    </tr>
                                </table>
                            </form>
                        </div>

                        <div class="chatbot-preview">
                            <h3><?php esc_html_e('Live Preview', 'convertybot'); ?></h3>
                            <div class="preview-container">
                                <div id="chatbot-preview" class="chatbot-widget-preview">
                                    <div class="chatbot-header">
                                        <span class="header-text"><?php echo esc_html(stripslashes($options['header_text'] ?? __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></span>
                                    </div>
                                    <div class="chatbot-body">
                                        <div class="chat-messages">
                                            <div class="message bot-message">
                                                <span class="message-text"><?php echo esc_html(stripslashes($options['header_text'] ?? __('Hello! How can I help you find the perfect product?', 'convertybot'))); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                    <div class="chatbot-footer">
                                        <button type="button" class="chat-button"><?php echo esc_html(stripslashes($options['button_text'] ?? __('Chat with AI Assistant', 'convertybot'))); ?></button>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    
                    <div class="setup-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-setup&step=1')); ?>" class="button button-secondary">
                            <?php esc_html_e('Previous', 'convertybot'); ?>
                        </a>
                        <button type="button" id="next-step-2" class="button button-primary">
                            <?php esc_html_e('Next', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
            
            <?php elseif ($current_step === 3): ?>
                <div class="setup-step step-export">
                    <h2><?php esc_html_e('Product Export', 'convertybot'); ?></h2>
                    <p><?php esc_html_e('Export your products to the AI backend for intelligent recommendations.', 'convertybot'); ?></p>
                    
                    <div class="export-info">
                        <?php
                        $product_count = wp_count_posts('product')->publish;
                        ?>
                        <?php /* translators: %d: number of products in the WooCommerce store */ ?>
                        <p><?php printf(esc_html__('We found %d products in your store. These will be exported to the AI backend in batches of 500.', 'convertybot'), intval($product_count)); ?></p>
                        
                        <div class="export-details">
                            <h3><?php esc_html_e('What will be exported:', 'convertybot'); ?></h3>
                            <ul>
                                <li><?php esc_html_e('Product names and descriptions', 'convertybot'); ?></li>
                                <li><?php esc_html_e('Categories and tags', 'convertybot'); ?></li>
                                <li><?php esc_html_e('Prices and inventory status', 'convertybot'); ?></li>
                                <li><?php esc_html_e('Product images', 'convertybot'); ?></li>
                                <li><?php esc_html_e('Customer reviews and ratings', 'convertybot'); ?></li>
                                <li><?php esc_html_e('Product attributes and variations', 'convertybot'); ?></li>
                            </ul>
                        </div>
                    </div>
                    
                    <div class="export-progress" style="display: none;">
                        <div class="progress-bar">
                            <div class="progress-fill" style="width: 0%;"></div>
                        </div>
                        <div class="progress-text">
                            <span id="progress-percentage">0%</span>
                            <span id="progress-status"><?php esc_html_e('Preparing export...', 'convertybot'); ?></span>
                        </div>
                    </div>
                    
                    <div class="export-result" style="display: none;"></div>
                    
                    <div class="setup-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-setup&step=2')); ?>" class="button button-secondary">
                            <?php esc_html_e('Previous', 'convertybot'); ?>
                        </a>
                        <button type="button" id="start-export" class="button button-primary button-large">
                            <?php esc_html_e('Start Export', 'convertybot'); ?>
                        </button>
                        <button type="button" id="skip-export" class="button button-secondary" style="display: none;">
                            <?php esc_html_e('Skip for Now', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
            
            <?php elseif ($current_step === 4): ?>
                <div class="setup-step step-complete">
                    <div class="completion-message">
                        <span class="dashicons dashicons-yes-alt success-icon"></span>
                        <h2><?php esc_html_e('Setup Complete!', 'convertybot'); ?></h2>
                        <p><?php esc_html_e('Your ConvertyBot is now ready to help your customers.', 'convertybot'); ?></p>
                    </div>
                    
                    <div class="next-steps">
                        <h3><?php esc_html_e('What\'s next?', 'convertybot'); ?></h3>
                        <div class="next-steps-grid">
                            <div class="next-step-item">
                                <h4><?php esc_html_e('Configure Coupon Rules', 'convertybot'); ?></h4>
                                <p><?php esc_html_e('Set up automatic discount generation rules based on customer behavior.', 'convertybot'); ?></p>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-coupons')); ?>" class="button button-secondary"><?php esc_html_e('Configure Coupons', 'convertybot'); ?></a>
                            </div>
                            <div class="next-step-item">
                                <h4><?php esc_html_e('View Analytics', 'convertybot'); ?></h4>
                                <p><?php esc_html_e('Monitor your chatbot\'s performance and customer interactions.', 'convertybot'); ?></p>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot-analytics')); ?>" class="button button-secondary"><?php esc_html_e('View Analytics', 'convertybot'); ?></a>
                            </div>
                            <div class="next-step-item">
                                <h4><?php esc_html_e('Test Your Chatbot', 'convertybot'); ?></h4>
                                <p><?php esc_html_e('Visit your store to see the chatbot in action.', 'convertybot'); ?></p>
                                <a href="<?php echo esc_url(get_permalink(wc_get_page_id('shop'))); ?>" class="button button-secondary" target="_blank"><?php esc_html_e('Visit Store', 'convertybot'); ?></a>
                            </div>
                        </div>
                    </div>
                    
                    <div class="setup-actions">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=convertybot')); ?>" class="button button-primary button-large">
                            <?php esc_html_e('Go to Dashboard', 'convertybot'); ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<?php /* Inline scripts removed - now loaded via wp_enqueue_script('convertybot-admin-setup-wizard') */ ?>