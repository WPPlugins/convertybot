<?php
/**
 * Configuration Page Template
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
?>

<div class="wrap convertybot-config">
    <h1><?php esc_html_e('ConvertyBot Configuration', 'convertybot'); ?></h1>

    <div class="nav-tab-wrapper">
        <a href="#general" class="nav-tab nav-tab-active"><?php esc_html_e('General Settings', 'convertybot'); ?></a>
        <a href="#persona" class="nav-tab"><?php esc_html_e('Persona & Voice', 'convertybot'); ?></a>
        <a href="#appearance" class="nav-tab"><?php esc_html_e('Appearance', 'convertybot'); ?></a>
        <a href="#behavior" class="nav-tab"><?php esc_html_e('Behavior', 'convertybot'); ?></a>
        <a href="#sounds" class="nav-tab"><?php esc_html_e('Sound & Notifications', 'convertybot'); ?></a>
        <a href="#advanced" class="nav-tab"><?php esc_html_e('Advanced Features', 'convertybot'); ?></a>
    </div>

    <form id="config-form" method="post" action="">
        <?php wp_nonce_field('convertybot_admin_nonce', 'nonce'); ?>

        <!-- General Settings Tab -->
        <div id="general" class="tab-content active">
            <h2><?php esc_html_e('General Settings', 'convertybot'); ?></h2>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="chatbot_enabled"><?php esc_html_e('Enable Chatbot', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="chatbot_enabled" name="chatbot_enabled" value="1" <?php checked($options['chatbot_enabled'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Enable or disable the ConvertyBot on your website.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="show_on_pages"><?php esc_html_e('Show on Pages', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <?php
                        $show_on_pages = $options['show_on_pages'] ?? array('shop', 'product', 'cart');
                        $page_options = array(
                            'shop' => esc_html__('Shop Page', 'convertybot'),
                            'product' => esc_html__('Product Pages', 'convertybot'),
                            'cart' => esc_html__('Cart Page', 'convertybot'),
                            'checkout' => esc_html__('Checkout Page', 'convertybot'),
                            'account' => esc_html__('Account Pages', 'convertybot'),
                            'all' => esc_html__('All Pages', 'convertybot')
                        );

                        foreach ($page_options as $value => $label): ?>
                            <label>
                                <input type="checkbox" name="show_on_pages[]" value="<?php echo esc_attr($value); ?>" <?php checked(in_array($value, $show_on_pages)); ?>>
                                <?php echo esc_html($label); ?>
                            </label><br>
                        <?php endforeach; ?>
                        <p class="description"><?php esc_html_e('Select which pages the chatbot should appear on.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="auto_open"><?php esc_html_e('Auto Open Chat', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="auto_open" name="auto_open" value="1" <?php checked($options['auto_open'] ?? false); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Automatically open the chat window when visitors load the page.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="engagement_tracking"><?php esc_html_e('Enable Tracking', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="engagement_tracking" name="engagement_tracking" value="1" <?php checked($options['engagement_tracking'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Track user interactions and engagement for analytics.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="show_cookie_consent"><?php esc_html_e('Show Cookie Consent Banner', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="show_cookie_consent" name="show_cookie_consent" value="1" <?php checked($options['show_cookie_consent'] ?? false); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description">
                            <?php esc_html_e('Display ConvertyBot\'s cookie consent banner to visitors. Disable this if your store already has a cookie consent plugin.', 'convertybot'); ?>
                            <br>
                            <strong><?php esc_html_e('When disabled:', 'convertybot'); ?></strong> <?php esc_html_e('Tracking starts automatically (implied consent).', 'convertybot'); ?>
                            <br>
                            <strong><?php esc_html_e('When enabled:', 'convertybot'); ?></strong> <?php esc_html_e('Tracking waits for visitor consent via the banner.', 'convertybot'); ?>
                        </p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Persona & Voice Tab -->
        <div id="persona" class="tab-content">
            <h2><?php esc_html_e('Persona & Voice Settings', 'convertybot'); ?></h2>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="chatbot_name"><?php esc_html_e('Chatbot Name', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <input type="text" id="chatbot_name" name="chatbot_name" value="<?php echo esc_attr(stripslashes($options['chatbot_name'] ?? 'Gabriel')); ?>" class="regular-text">
                        <p class="description"><?php esc_html_e('The name your customers will see. Popular choices: Gabriel, Sophia, Alex, Emma, Marcus, Luna.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="chatbot_gender"><?php esc_html_e('Avatar Style', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <select id="chatbot_gender" name="chatbot_gender">
                            <option value="male" <?php selected($options['chatbot_gender'] ?? 'male', 'male'); ?>><?php esc_html_e('Male Avatar', 'convertybot'); ?></option>
                            <option value="female" <?php selected($options['chatbot_gender'] ?? 'male', 'female'); ?>><?php esc_html_e('Female Avatar', 'convertybot'); ?></option>
                            <option value="neutral" <?php selected($options['chatbot_gender'] ?? 'male', 'neutral'); ?>><?php esc_html_e('Neutral Avatar', 'convertybot'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose the avatar style that matches your chatbot\'s persona.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="chatbot_persona"><?php esc_html_e('Personality Type', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <select id="chatbot_persona" name="chatbot_persona">
                            <option value="friendly" <?php selected($options['chatbot_persona'] ?? 'friendly', 'friendly'); ?>><?php esc_html_e('Friendly & Approachable', 'convertybot'); ?></option>
                            <option value="professional" <?php selected($options['chatbot_persona'] ?? 'friendly', 'professional'); ?>><?php esc_html_e('Professional & Formal', 'convertybot'); ?></option>
                            <option value="casual" <?php selected($options['chatbot_persona'] ?? 'friendly', 'casual'); ?>><?php esc_html_e('Casual & Relaxed', 'convertybot'); ?></option>
                            <option value="expert" <?php selected($options['chatbot_persona'] ?? 'friendly', 'expert'); ?>><?php esc_html_e('Expert & Knowledgeable', 'convertybot'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('The personality style affects both avatar and conversation tone.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="welcome_message"><?php esc_html_e('Welcome Message', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <?php
                        $default_welcome = sprintf(
                            /* translators: %s: chatbot name */
                            __("Hi there! I'm %s, your personal shopping assistant. How can I help you find the perfect product today?", 'convertybot'),
                            $options['chatbot_name'] ?? 'Gabriel'
                        );
                        ?>
                        <textarea id="welcome_message" name="welcome_message" rows="3" class="large-text"><?php echo esc_textarea(stripslashes($options['welcome_message'] ?? $default_welcome)); ?></textarea>
                        <p class="description"><?php esc_html_e('The first message customers see when opening the chat. Use {name} to insert the chatbot name.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="typing_speed"><?php esc_html_e('Typing Speed', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <select id="typing_speed" name="typing_speed">
                            <option value="slow" <?php selected($options['typing_speed'] ?? 'normal', 'slow'); ?>><?php esc_html_e('Slow & Deliberate', 'convertybot'); ?></option>
                            <option value="normal" <?php selected($options['typing_speed'] ?? 'normal', 'normal'); ?>><?php esc_html_e('Natural Pace', 'convertybot'); ?></option>
                            <option value="fast" <?php selected($options['typing_speed'] ?? 'normal', 'fast'); ?>><?php esc_html_e('Quick & Efficient', 'convertybot'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('How quickly the chatbot types out responses for a more human-like experience.', 'convertybot'); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Appearance Tab -->
        <div id="appearance" class="tab-content">
            <h2><?php esc_html_e('Appearance Settings', 'convertybot'); ?></h2>

            <div class="appearance-settings-container">
                <div class="settings-form">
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
                                <input type="color" id="secondary_color" name="secondary_color" value="<?php echo esc_attr($options['secondary_color'] ?? '#667eea'); ?>">
                                <p class="description"><?php esc_html_e('Default: Purple (#667eea)', 'convertybot'); ?></p>
                            </td>
                        </tr>
                        <tr>
                            <th scope="row">
                                <label for="accent_color"><?php esc_html_e('Accent Color (Gradient End)', 'convertybot'); ?></label>
                                <p class="description"><?php esc_html_e('Creates gradient effect with primary color', 'convertybot'); ?></p>
                            </th>
                            <td>
                                <input type="color" id="accent_color" name="accent_color" value="<?php echo esc_attr($options['accent_color'] ?? '#764ba2'); ?>">
                                <p class="description"><?php esc_html_e('Default: Dark Purple (#764ba2)', 'convertybot'); ?></p>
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
                                <button class="chat-button"><?php echo esc_html(stripslashes($options['button_text'] ?? __('Chat with AI Assistant', 'convertybot'))); ?></button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Behavior Tab -->
        <div id="behavior" class="tab-content">
            <h2><?php esc_html_e('Behavior Settings', 'convertybot'); ?></h2>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="response_delay"><?php esc_html_e('Response Delay (ms)', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="response_delay" name="response_delay" value="<?php echo esc_attr($options['response_delay'] ?? 1500); ?>" min="0" max="10000" class="small-text">
                        <p class="description"><?php esc_html_e('Delay before showing chatbot responses to simulate typing.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="max_suggestions"><?php esc_html_e('Max Product Suggestions', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="max_suggestions" name="max_suggestions" value="<?php echo esc_attr($options['max_suggestions'] ?? 5); ?>" min="1" max="10" class="small-text">
                        <p class="description"><?php esc_html_e('Maximum number of products to suggest in responses.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="session_timeout"><?php esc_html_e('Session Timeout (minutes)', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <input type="number" id="session_timeout" name="session_timeout" value="<?php echo esc_attr($options['session_timeout'] ?? 30); ?>" min="5" max="120" class="small-text">
                        <p class="description"><?php esc_html_e('How long to keep chat sessions active without interaction.', 'convertybot'); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Sound & Notifications Tab -->
        <div id="sounds" class="tab-content">
            <h2><?php esc_html_e('Sound & Notifications', 'convertybot'); ?></h2>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="sound_enabled"><?php esc_html_e('Enable Sounds', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="sound_enabled" name="sound_enabled" value="1" <?php checked($options['sound_enabled'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Enable sound notifications for new messages and interactions.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="sound_volume"><?php esc_html_e('Sound Volume', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <input type="range" id="sound_volume" name="sound_volume" min="0" max="1" step="0.1" value="<?php echo esc_attr($options['sound_volume'] ?? 0.5); ?>" oninput="this.nextElementSibling.value = Math.round(this.value * 100) + '%'">
                        <output><?php echo esc_html( number_format_i18n( round( ( $options['sound_volume'] ?? 0.5 ) * 100 ) ) ); ?>%</output>
                        <p class="description"><?php esc_html_e('Adjust the volume level for chat notifications.', 'convertybot'); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- Advanced Features Tab -->
        <div id="advanced" class="tab-content">
            <h2><?php esc_html_e('Advanced Features', 'convertybot'); ?></h2>

            <table class="form-table">
                <tr>
                    <th scope="row">
                        <label for="show_timestamps"><?php esc_html_e('Show Message Timestamps', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="show_timestamps" name="show_timestamps" value="1" <?php checked($options['show_timestamps'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Display timestamps on chat messages.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="show_typing_indicator"><?php esc_html_e('Show Typing Indicator', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="show_typing_indicator" name="show_typing_indicator" value="1" <?php checked($options['show_typing_indicator'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Show typing animation when AI is responding.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="conversation_persistence"><?php esc_html_e('Remember Conversations', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="conversation_persistence" name="conversation_persistence" value="1" <?php checked($options['conversation_persistence'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Save conversation history in browser for returning visitors.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="emoji_reactions"><?php esc_html_e('Emoji Reactions', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="emoji_reactions" name="emoji_reactions" value="1" <?php checked($options['emoji_reactions'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Allow customers to react to messages with emojis.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="show_online_status"><?php esc_html_e('Show Online Status', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="show_online_status" name="show_online_status" value="1" <?php checked($options['show_online_status'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Display online/offline indicator in chat header.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="response_suggestions"><?php esc_html_e('Quick Response Suggestions', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <label class="switch">
                            <input type="checkbox" id="response_suggestions" name="response_suggestions" value="1" <?php checked($options['response_suggestions'] ?? true); ?>>
                            <span class="slider"></span>
                        </label>
                        <p class="description"><?php esc_html_e('Show suggested quick responses to help customers.', 'convertybot'); ?></p>
                    </td>
                </tr>

                <tr>
                    <th scope="row">
                        <label for="theme_mode"><?php esc_html_e('Theme Mode', 'convertybot'); ?></label>
                    </th>
                    <td>
                        <select id="theme_mode" name="theme_mode">
                            <option value="light" <?php selected($options['theme_mode'] ?? 'auto', 'light'); ?>><?php esc_html_e('Light Mode', 'convertybot'); ?></option>
                            <option value="dark" <?php selected($options['theme_mode'] ?? 'auto', 'dark'); ?>><?php esc_html_e('Dark Mode', 'convertybot'); ?></option>
                            <option value="auto" <?php selected($options['theme_mode'] ?? 'auto', 'auto'); ?>><?php esc_html_e('Auto (Follow System)', 'convertybot'); ?></option>
                        </select>
                        <p class="description"><?php esc_html_e('Choose the color theme for the chatbot interface.', 'convertybot'); ?></p>
                    </td>
                </tr>
            </table>
        </div>

        <!-- API Settings are now managed automatically by the plugin -->

        <div id="config-result" style="margin-top: 20px;"></div>

        <p class="submit">
            <input type="submit" name="submit" class="button-primary" value="<?php esc_attr_e('Save Configuration', 'convertybot'); ?>">
        </p>
    </form>
</div>

<?php /* Inline styles removed - now loaded via wp_enqueue_style('convertybot-admin-configuration') */ ?>
<?php /* Inline scripts removed - now loaded via wp_enqueue_script('convertybot-admin-configuration') */ ?>
