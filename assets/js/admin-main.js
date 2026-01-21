/**
 * ConvertyBot Admin Main Page Scripts
 * Extracted from templates/admin/main.php for WordPress compliance
 */
jQuery(document).ready(function($) {
    // Refresh status button (just for show - refreshes the page)
    $('#refresh-status').on('click', function() {
        $(this).prop('disabled', true).text(convertyBotMain.refreshingText);
        setTimeout(function() {
            location.reload();
        }, 1000);
    });
});
