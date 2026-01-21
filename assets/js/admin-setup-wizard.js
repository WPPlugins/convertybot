/**
 * ConvertyBot Admin Setup Wizard Scripts
 * Extracted from templates/admin/setup-wizard.php for WordPress compliance
 */
jQuery(document).ready(function($) {
    // Update preview colors dynamically with gradient support
    function updatePreviewColors() {
        var primaryColor = $('#secondary_color').val() || '#040404';
        var accentColor = $('#accent_color').val() || '#2a2a2a';
        var backgroundColor = $('#background_color').val() || '#ffffff';

        // Update CSS variables
        document.documentElement.style.setProperty('--preview-primary', primaryColor);
        document.documentElement.style.setProperty('--preview-accent', accentColor);

        // Update button and header with gradient
        var gradient = 'linear-gradient(135deg, ' + primaryColor + ' 0%, ' + accentColor + ' 100%)';
        $('#chatbot-preview .chat-button').css('background', gradient);
        $('#chatbot-preview .chatbot-header').css('background', gradient);

        // Update background color on the preview AND all inner elements
        // The inner elements (.chatbot-body, .chatbot-footer) have their own white background
        // so we need to update them as well for the background color to be visible
        $('#chatbot-preview').css('background-color', backgroundColor);
        $('#chatbot-preview .chatbot-body').css('background-color', backgroundColor);
        $('#chatbot-preview .chatbot-footer').css('background-color', backgroundColor);
    }

    // Initialize on page load
    updatePreviewColors();

    // Update on color change
    $('#secondary_color, #accent_color, #background_color').on('change input', function() {
        updatePreviewColors();
    });

    // Update text previews
    $('#header_text').on('input', function() {
        $('#chatbot-preview .header-text, #chatbot-preview .message-text').text($(this).val());
    });

    $('#button_text').on('input', function() {
        $('#chatbot-preview .chat-button').text($(this).val());
    });

    // Note: All navigation and export functionality is handled by admin.js
});
