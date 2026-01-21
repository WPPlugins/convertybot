<?php
/**
 * Configuration Page Template - Debug Version
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
?>

<div class="wrap convertybot-config">
    <h1>ConvertyBot Configuration - Debug</h1>
    
    <div style="background: #fff; padding: 20px; border: 1px solid #ccd0d4; margin: 20px 0;">
        <h2>Debug Information</h2>
        <ul>
            <li><strong>Plugin Path:</strong> <?php echo esc_html(CONVERTYBOT_PLUGIN_PATH); ?></li>
            <li><strong>Plugin URL:</strong> <?php echo esc_html(CONVERTYBOT_PLUGIN_URL); ?></li>
            <li><strong>WordPress Version:</strong> <?php echo esc_html(get_bloginfo('version')); ?></li>
            <li><strong>PHP Version:</strong> <?php echo esc_html(PHP_VERSION); ?></li>
            <li><strong>Template Loaded Successfully:</strong> YES</li>
            <li><strong>Options Count:</strong> <?php echo esc_html(count($options)); ?></li>
        </ul>

        <h3>Current Options</h3>
        <pre style="background: #f0f0f0; padding: 10px; overflow: auto;"><?php echo esc_html(print_r($options, true)); ?></pre>
    </div>
    
    <div class="notice notice-info">
        <p>If you can see this debug page, the basic configuration page loading is working. The issue might be with the complex template.</p>
    </div>
    
    <form method="post" action="">
        <?php wp_nonce_field('convertybot_config_nonce', 'convertybot_config_nonce'); ?>
        
        <table class="form-table">
            <tr>
                <th scope="row">
                    <label for="test_field">Test Field</label>
                </th>
                <td>
                    <input type="text" id="test_field" name="test_field" value="Configuration page is working!" class="regular-text">
                    <p class="description">This is a simple test field.</p>
                </td>
            </tr>
        </table>
        
        <p class="submit">
            <input type="submit" name="submit" class="button-primary" value="Test Save">
        </p>
    </form>
</div>