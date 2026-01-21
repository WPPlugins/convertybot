<?php
/**
 * Admin Conversations Template
 * Comprehensive conversation history viewer with search, filter, export, and real-time features
 */

// Prevent direct access
if (!defined('ABSPATH')) {
    exit;
}

$options = get_option('convertybot_options', array());
?>

<?php
// Pass PHP data to external JavaScript via wp_add_inline_script
$plugin_instance = convertybot();
$conversations_config = array(
    'ajaxurl' => admin_url('admin-ajax.php'),
    'adminUrl' => admin_url(),
    'nonce' => wp_create_nonce('convertybot_conversations_nonce'),
    'apiUrl' => ($plugin_instance && method_exists($plugin_instance, 'get_api_url')) ? $plugin_instance->get_api_url() : '',
    'currentUser' => array(
        'id' => get_current_user_id(),
        'display_name' => wp_get_current_user()->display_name,
        'user_login' => wp_get_current_user()->user_login,
        'user_email' => wp_get_current_user()->user_email
    ),
    'strings' => array(
        'loading' => __('Loading...', 'convertybot'),
        'error' => __('An error occurred. Please try again.', 'convertybot'),
        'no_conversations' => __('No conversations found.', 'convertybot'),
        'export_success' => __('Export completed successfully!', 'convertybot'),
        'export_error' => __('Export failed. Please try again.', 'convertybot'),
        'note_saved' => __('Note saved successfully!', 'convertybot'),
        'conversations_deleted' => __('Selected conversations deleted.', 'convertybot'),
        'confirm_delete' => __('Are you sure you want to delete the selected conversations?', 'convertybot'),
        'realtime_connected' => __('Real-time updates active', 'convertybot'),
        'realtime_disconnected' => __('Real-time connection lost', 'convertybot'),
        'bot_message' => __('AI Assistant', 'convertybot'),
        'user_message' => __('User', 'convertybot'),
        'ai_assistant' => __('AI Assistant', 'convertybot'),
        'user_label' => __('User', 'convertybot'),
        'status_active' => __('Active', 'convertybot'),
        'status_ended' => __('Ended', 'convertybot'),
        'status_abandoned' => __('Abandoned', 'convertybot'),
        'status_issues' => __('Issues', 'convertybot')
    )
);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- wp_json_encode returns safely encoded JSON for script data
wp_add_inline_script(
    'convertybot-conversations-js',
    'window.ajaxurl = ' . wp_json_encode(admin_url('admin-ajax.php')) . ';' .
    'window.nonce = ' . wp_json_encode(wp_create_nonce('convertybot_conversations_nonce')) . ';' .
    'window.convertyBotConversationsConfig = ' . wp_json_encode($conversations_config) . ';' .
    'console.log("Conversations config initialized:", window.convertyBotConversationsConfig);',
    'before'
);

// Initialize conversations after the main script loads
wp_add_inline_script(
    'convertybot-conversations-js',
    'jQuery(document).ready(function($) {
        if (typeof window.convertyBotConversations !== "undefined" && typeof window.convertyBotConversations.init === "function") {
            console.log("Initializing ConvertyBot Conversations...");
            window.convertyBotConversations.init();
        } else {
            console.error("ConvertyBot Conversations not loaded properly");
        }
    });',
    'after'
);
?>

<div class="wrap convertybot-conversations">
    <h1 class="wp-heading-inline">
        <?php esc_html_e('Conversation History', 'convertybot'); ?>
        <span class="conversations-count" id="conversationsCount">(0)</span>
    </h1>
    
    <div class="page-title-action">
        <button type="button" class="button button-primary" id="refreshConversations">
            <span class="dashicons dashicons-update"></span>
            <?php esc_html_e('Refresh', 'convertybot'); ?>
        </button>
        <button type="button" class="button" id="exportAllConversations">
            <span class="dashicons dashicons-download"></span>
            <?php esc_html_e('Export All', 'convertybot'); ?>
        </button>
    </div>

    <hr class="wp-header-end">

    <!-- Search and Filter Controls -->
    <div class="conversations-toolbar">
        <div class="search-box">
            <input type="search" id="conversationSearch" placeholder="<?php echo esc_attr__('Search by user email, message content...', 'convertybot'); ?>" />
            <button type="button" class="button search-submit">
                <span class="dashicons dashicons-search"></span>
            </button>
        </div>

        <div class="filter-controls">
            <select id="statusFilter">
                <option value=""><?php esc_html_e('All Statuses', 'convertybot'); ?></option>
                <option value="active"><?php esc_html_e('Active', 'convertybot'); ?></option>
                <option value="ended"><?php esc_html_e('Ended', 'convertybot'); ?></option>
                <option value="abandoned"><?php esc_html_e('Abandoned', 'convertybot'); ?></option>
                <option value="transferred"><?php esc_html_e('Transferred', 'convertybot'); ?></option>
            </select>

            <select id="dateFilter">
                <option value=""><?php esc_html_e('All Time', 'convertybot'); ?></option>
                <option value="today"><?php esc_html_e('Today', 'convertybot'); ?></option>
                <option value="yesterday"><?php esc_html_e('Yesterday', 'convertybot'); ?></option>
                <option value="week"><?php esc_html_e('This Week', 'convertybot'); ?></option>
                <option value="month"><?php esc_html_e('This Month', 'convertybot'); ?></option>
                <option value="custom"><?php esc_html_e('Custom Range', 'convertybot'); ?></option>
            </select>

            <div id="customDateRange" class="custom-date-range" style="display: none;">
                <input type="date" id="dateFrom" />
                <span>to</span>
                <input type="date" id="dateTo" />
            </div>

            <select id="sortFilter">
                <option value="date_desc"><?php esc_html_e('Latest First', 'convertybot'); ?></option>
                <option value="date_asc"><?php esc_html_e('Oldest First', 'convertybot'); ?></option>
                <option value="duration_desc"><?php esc_html_e('Longest Duration', 'convertybot'); ?></option>
                <option value="messages_desc"><?php esc_html_e('Most Messages', 'convertybot'); ?></option>
            </select>

            <button type="button" class="button" id="clearFilters">
                <?php esc_html_e('Clear Filters', 'convertybot'); ?>
            </button>
        </div>

        <div class="bulk-actions">
            <select id="bulkAction">
                <option value=""><?php esc_html_e('Bulk Actions', 'convertybot'); ?></option>
                <option value="export_selected"><?php esc_html_e('Export Selected', 'convertybot'); ?></option>
                <option value="delete_selected"><?php esc_html_e('Delete Selected', 'convertybot'); ?></option>
                <option value="mark_resolved"><?php esc_html_e('Mark as Resolved', 'convertybot'); ?></option>
                <option value="add_tag"><?php esc_html_e('Add Tag', 'convertybot'); ?></option>
            </select>
            <button type="button" class="button" id="applyBulkAction" disabled>
                <?php esc_html_e('Apply', 'convertybot'); ?>
            </button>
        </div>
    </div>

    <!-- Real-time Status Indicator -->
    <div class="realtime-status">
        <span class="status-indicator" id="realtimeStatus">
            <span class="dashicons dashicons-clock"></span>
            <?php esc_html_e('Connecting...', 'convertybot'); ?>
        </span>
    </div>

    <!-- Conversations Container -->
    <div class="conversations-container">
        <!-- Conversation List -->
        <div class="conversations-list" id="conversationsList">
            <div class="loading-spinner">
                <span class="spinner is-active"></span>
                <?php esc_html_e('Loading conversations...', 'convertybot'); ?>
            </div>
        </div>

        <!-- Conversation Viewer -->
        <div class="conversation-viewer" id="conversationViewer" style="display: none;">
            <div class="conversation-header">
                <button type="button" class="button-link back-to-list" id="backToList">
                    <span class="dashicons dashicons-arrow-left-alt"></span>
                    <?php esc_html_e('Back to List', 'convertybot'); ?>
                </button>

                <div class="conversation-meta">
                    <h3 id="conversationTitle"><?php esc_html_e('Conversation Details', 'convertybot'); ?></h3>
                    <div class="meta-details" id="conversationMeta"></div>
                </div>

                <div class="conversation-actions">
                    <button type="button" class="button" id="exportConversation">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Export', 'convertybot'); ?>
                    </button>
                    <button type="button" class="button" id="addNote">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Add Note', 'convertybot'); ?>
                    </button>
                    <button type="button" class="button" id="addTag">
                        <span class="dashicons dashicons-tag"></span>
                        <?php esc_html_e('Add Tag', 'convertybot'); ?>
                    </button>
                </div>
            </div>

            <!-- Admin Notes Section -->
            <div class="admin-notes-section" id="adminNotesSection">
                <div class="section-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 15px; padding: 10px; background: #f9f9f9; border-radius: 5px;">
                    <h4 style="margin: 0;"><?php esc_html_e('Admin Notes & Tags', 'convertybot'); ?></h4>
                    <div class="section-actions" style="display: flex; gap: 10px;">
                        <button type="button" class="button" id="addNoteInline" style="display: inline-flex; align-items: center; gap: 5px;">
                            <span class="dashicons dashicons-edit"></span>
                            <?php esc_html_e('Add Note', 'convertybot'); ?>
                        </button>
                        <button type="button" class="button" id="addTagInline" style="display: inline-flex; align-items: center; gap: 5px;">
                            <span class="dashicons dashicons-tag"></span>
                            <?php esc_html_e('Add Tag', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
                <div class="notes-container" id="notesContainer"></div>
                <div class="add-note-form" id="addNoteForm" style="display: none;">
                    <textarea id="noteText" placeholder="<?php echo esc_attr__('Add your note here...', 'convertybot'); ?>"></textarea>
                    <div class="note-actions" style="display: flex; flex-direction: column; gap: 10px;">
                        <div class="note-form-row" style="display: flex; gap: 10px; align-items: center;">
                            <input type="text" id="noteTags" placeholder="<?php echo esc_attr__('Tags (comma-separated)', 'convertybot'); ?>" style="flex: 1;" />
                            <select id="notePriority" style="min-width: 140px; padding: 8px; border-radius: 4px; border: 1px solid #ddd; background: white;">
                                <option value="low" style="color: #28a745;"><?php esc_html_e('Low Priority', 'convertybot'); ?></option>
                                <option value="medium" selected style="color: #ffc107;"><?php esc_html_e('Medium Priority', 'convertybot'); ?></option>
                                <option value="high" style="color: #fd7e14;"><?php esc_html_e('High Priority', 'convertybot'); ?></option>
                                <option value="urgent" style="color: #dc3545;"><?php esc_html_e('Urgent', 'convertybot'); ?></option>
                            </select>
                        </div>
                        <div class="note-form-buttons" style="display: flex; gap: 10px; justify-content: flex-end;">
                            <button type="button" class="button button-primary" id="saveNote">
                                <?php esc_html_e('Save Note', 'convertybot'); ?>
                            </button>
                            <button type="button" class="button" id="cancelNote">
                                <?php esc_html_e('Cancel', 'convertybot'); ?>
                            </button>
                        </div>
                    </div>
                </div>
                
                <div class="add-tag-form" id="addTagForm" style="display: none;">
                    <div class="tag-actions">
                        <input type="text" id="tagInput" placeholder="<?php echo esc_attr__('Enter tags (comma-separated)', 'convertybot'); ?>" />
                        <button type="button" class="button button-primary" id="saveTag">
                            <?php esc_html_e('Save Tags', 'convertybot'); ?>
                        </button>
                        <button type="button" class="button" id="cancelTag">
                            <?php esc_html_e('Cancel', 'convertybot'); ?>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Conversation Messages -->
            <div class="conversation-messages" id="conversationMessages">
                <div class="messages-container" id="messagesContainer"></div>
                <div class="messages-loading">
                    <span class="spinner is-active"></span>
                    <?php esc_html_e('Loading messages...', 'convertybot'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Pagination -->
    <div class="tablenav bottom">
        <div class="alignleft actions">
            <div class="pagination-info" id="paginationInfo"></div>
        </div>
        <div class="tablenav-pages" id="paginationControls"></div>
    </div>
</div>

<!-- Export Modal -->
<div id="exportModal" class="convertybot-modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?php esc_html_e('Export Conversations', 'convertybot'); ?></h3>
            <button type="button" class="modal-close" id="closeExportModal">
                <span class="dashicons dashicons-no"></span>
            </button>
        </div>
        <div class="modal-body">
            <div class="export-options">
                <h4><?php esc_html_e('Export Format', 'convertybot'); ?></h4>
                <label class="export-format">
                    <input type="radio" name="exportFormat" value="csv" checked />
                    <span class="format-icon"></span>
                    <?php esc_html_e('CSV Data', 'convertybot'); ?>
                    <small><?php esc_html_e('Spreadsheet-friendly format for analysis', 'convertybot'); ?></small>
                </label>
                <label class="export-format">
                    <input type="radio" name="exportFormat" value="excel" />
                    <span class="format-icon"></span>
                    <?php esc_html_e('Excel Spreadsheet', 'convertybot'); ?>
                    <small><?php esc_html_e('Professional spreadsheet with formatted data', 'convertybot'); ?></small>
                </label>
                <label class="export-format">
                    <input type="radio" name="exportFormat" value="json" />
                    <span class="format-icon"></span>
                    <?php esc_html_e('JSON Data', 'convertybot'); ?>
                    <small><?php esc_html_e('Complete data export with all metadata', 'convertybot'); ?></small>
                </label>
            </div>

            <div class="export-filters">
                <h4><?php esc_html_e('Include in Export', 'convertybot'); ?></h4>
                <label><input type="checkbox" name="includeMessages" checked /> <?php esc_html_e('Message Content', 'convertybot'); ?></label>
                <label><input type="checkbox" name="includeReactions" checked /> <?php esc_html_e('Emoji Reactions', 'convertybot'); ?></label>
                <label><input type="checkbox" name="includeMetadata" checked /> <?php esc_html_e('User Metadata', 'convertybot'); ?></label>
                <label><input type="checkbox" name="includeProducts" checked /> <?php esc_html_e('Products Discussed', 'convertybot'); ?></label>
                <label><input type="checkbox" name="includeCoupons" checked /> <?php esc_html_e('Coupons Generated', 'convertybot'); ?></label>
                <label><input type="checkbox" name="includeNotes" /> <?php esc_html_e('Admin Notes', 'convertybot'); ?></label>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="button" id="cancelExport">
                <?php esc_html_e('Cancel', 'convertybot'); ?>
            </button>
            <button type="button" class="button button-primary" id="startExport">
                <?php esc_html_e('Export', 'convertybot'); ?>
            </button>
        </div>
    </div>
</div>

<!-- Quick Note Modal -->
<div id="quickNoteModal" class="convertybot-modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?php esc_html_e('Add Note to Conversation', 'convertybot'); ?></h3>
            <button type="button" class="modal-close" id="closeQuickNoteModal">
                <span class="dashicons dashicons-no"></span>
            </button>
        </div>
        <div class="modal-body">
            <div class="note-form">
                <label for="quickNoteText"><?php esc_html_e('Note:', 'convertybot'); ?></label>
                <textarea id="quickNoteText" placeholder="<?php echo esc_attr__('Add your note here...', 'convertybot'); ?>" rows="4"></textarea>
                
                <div class="form-row" style="display: flex; gap: 15px; margin-bottom: 15px; align-items: flex-end;">
                    <div class="form-group" style="flex: 1;">
                        <label for="quickNoteTags" style="display: block; margin-bottom: 5px; font-weight: bold; color: #333;"><?php esc_html_e('Tags (comma-separated):', 'convertybot'); ?></label>
                        <input type="text" id="quickNoteTags" placeholder="<?php echo esc_attr__('e.g., follow-up, issue, resolved', 'convertybot'); ?>" style="width: 100%; height: 38px; padding: 8px 12px; border: 1px solid #ddd; border-radius: 4px; font-size: 14px; box-sizing: border-box;" />
                    </div>
                    <div class="form-group" style="flex: 0 0 200px;">
                        <label for="quickNotePriority" style="display: block; margin-bottom: 5px; font-weight: bold; color: #333;"><?php esc_html_e('Priority:', 'convertybot'); ?></label>
                        <select id="quickNotePriority" style="width: 100%; height: 38px; padding: 8px 12px; border-radius: 4px; border: 1px solid #ddd; background: white; font-size: 14px; box-sizing: border-box;">
                            <option value="low" style="color: #28a745;"><?php esc_html_e('Low Priority', 'convertybot'); ?></option>
                            <option value="medium" selected style="color: #ffc107;"><?php esc_html_e('Medium Priority', 'convertybot'); ?></option>
                            <option value="high" style="color: #fd7e14;"><?php esc_html_e('High Priority', 'convertybot'); ?></option>
                            <option value="urgent" style="color: #dc3545;"><?php esc_html_e('Urgent', 'convertybot'); ?></option>
                        </select>
                    </div>
                </div>
                
                <div class="tag-suggestions">
                    <small><?php esc_html_e('Suggested tags:', 'convertybot'); ?></small>
                    <div class="tag-buttons">
                        <button type="button" class="tag-suggestion" data-tag="follow-up">follow-up</button>
                        <button type="button" class="tag-suggestion" data-tag="issue">issue</button>
                        <button type="button" class="tag-suggestion" data-tag="resolved">resolved</button>
                        <button type="button" class="tag-suggestion" data-tag="urgent">urgent</button>
                        <button type="button" class="tag-suggestion" data-tag="spam">spam</button>
                        <button type="button" class="tag-suggestion" data-tag="sale">sale</button>
                        <button type="button" class="tag-suggestion" data-tag="support">support</button>
                    </div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="button" id="cancelQuickNote">
                <?php esc_html_e('Cancel', 'convertybot'); ?>
            </button>
            <button type="button" class="button button-primary" id="saveQuickNote">
                <?php esc_html_e('Save Note', 'convertybot'); ?>
            </button>
        </div>
    </div>
</div>

<!-- Quick Tag Modal -->
<div id="quickTagModal" class="convertybot-modal" style="display: none;">
    <div class="modal-content">
        <div class="modal-header">
            <h3><?php esc_html_e('Add Tags to Conversation', 'convertybot'); ?></h3>
            <button type="button" class="modal-close" id="closeQuickTagModal">
                <span class="dashicons dashicons-no"></span>
            </button>
        </div>
        <div class="modal-body">
            <div class="tag-form">
                <label for="quickTagInput"><?php esc_html_e('Tags (comma-separated):', 'convertybot'); ?></label>
                <input type="text" id="quickTagInput" placeholder="<?php echo esc_attr__('e.g., follow-up, issue, resolved', 'convertybot'); ?>" />
                
                <div class="tag-suggestions">
                    <small><?php esc_html_e('Suggested tags:', 'convertybot'); ?></small>
                    <div class="tag-buttons">
                        <button type="button" class="tag-suggestion" data-tag="follow-up">follow-up</button>
                        <button type="button" class="tag-suggestion" data-tag="issue">issue</button>
                        <button type="button" class="tag-suggestion" data-tag="resolved">resolved</button>
                        <button type="button" class="tag-suggestion" data-tag="urgent">urgent</button>
                        <button type="button" class="tag-suggestion" data-tag="spam">spam</button>
                        <button type="button" class="tag-suggestion" data-tag="sale">sale</button>
                        <button type="button" class="tag-suggestion" data-tag="support">support</button>
                        <button type="button" class="tag-suggestion" data-tag="complaint">complaint</button>
                        <button type="button" class="tag-suggestion" data-tag="praise">praise</button>
                        <button type="button" class="tag-suggestion" data-tag="refund">refund</button>
                    </div>
                </div>

                <div class="current-tags">
                    <small><?php esc_html_e('Current tags:', 'convertybot'); ?></small>
                    <div id="currentTagsList"></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="button" id="cancelQuickTag">
                <?php esc_html_e('Cancel', 'convertybot'); ?>
            </button>
            <button type="button" class="button button-primary" id="saveQuickTag">
                <?php esc_html_e('Save Tags', 'convertybot'); ?>
            </button>
        </div>
    </div>
</div>

<!-- Conversation Template (Hidden) -->
<script type="text/html" id="conversationTemplate">
    <div class="conversation-item" data-conversation-id="{{id}}">
        <div class="conversation-checkbox">
            <input type="checkbox" class="conversation-select" value="{{id}}" />
        </div>
        <div class="conversation-content">
            <div class="conversation-main">
                <div class="user-info">
                    <div class="user-avatar"><img src="{{userAvatar}}" alt="{{userEmail}}" width="32" height="32" /></div>
                    <div class="user-details">
                        <strong class="user-email">{{userEmail}}</strong>
                        {{#if userIP}}<span class="user-ip">IP: {{userIP}}</span>{{/if}}
                    </div>
                </div>
                <div class="conversation-preview">
                    <div class="last-message">{{lastMessage}}</div>
                    <div class="message-count">{{messageCount}} messages</div>
                </div>
            </div>
            <div class="conversation-meta">
                <div class="status-badge status-{{status}}">{{statusText}}</div>
                <div class="conversation-time">{{timeAgoText}}</div>
                <div class="conversation-duration">{{duration}}</div>
                {{#if productsCount}}<div class="products-discussed">{{productsCount}} products</div>{{/if}}
                {{#if couponsCount}}<div class="coupons-generated">{{couponsCount}} coupons</div>{{/if}}
                {{#if tags}}
                <div class="conversation-tags">
                    {{#each tags}}
                    <span class="tag">{{this}}</span>
                    {{/each}}
                </div>
                {{/if}}
            </div>
        </div>
        <div class="conversation-actions">
            <button type="button" class="button-link view-conversation" data-conversation-id="{{id}}">
                <?php esc_html_e('View', 'convertybot'); ?>
            </button>
            <button type="button" class="button-link add-note-quick" data-conversation-id="{{id}}" title="<?php echo esc_attr__('Add Note', 'convertybot'); ?>">
                <span class="dashicons dashicons-edit"></span>
            </button>
            <button type="button" class="button-link add-tag-quick" data-conversation-id="{{id}}" title="<?php echo esc_attr__('Add Tag', 'convertybot'); ?>">
                <span class="dashicons dashicons-tag"></span>
            </button>
        </div>
    </div>
</script>

<!-- Message Template (Hidden) -->
<script type="text/html" id="messageTemplate">
    <div class="message-item {{messageType}}" data-message-id="{{id}}">
        <div class="message-avatar">
            {{#if avatar}}
                <img src="{{avatar}}" alt="{{author}}" class="avatar-img" width="32" height="32" />
            {{else}}
                <div class="avatar-placeholder">{{author.[0]}}</div>
            {{/if}}
        </div>
        <div class="message-content">
            <div class="message-header">
                <span class="message-author">{{author}}</span>
                <span class="message-time">{{timestamp}}</span>
                {{#if readReceipt}}<span class="read-receipt">✓✓</span>{{/if}}
            </div>
            <div class="message-body">{{{content}}}</div>
            {{#if reactions}}
            <div class="message-reactions">
                {{#each reactions}}
                <span class="reaction" data-emoji="{{emoji}}" data-count="{{count}}">
                    {{emoji}} {{count}}
                </span>
                {{/each}}
            </div>
            {{/if}}
            {{#if products}}
            <div class="message-products">
                <h5><?php esc_html_e('Products Mentioned', 'convertybot'); ?></h5>
                {{#each products}}
                <div class="product-mention">
                    <img src="{{image}}" alt="{{name}}" />
                    <span>{{name}} - {{price}}</span>
                </div>
                {{/each}}
            </div>
            {{/if}}
            {{#if coupons}}
            <div class="message-coupons">
                <h5><?php esc_html_e('Coupons Generated', 'convertybot'); ?></h5>
                {{#each coupons}}
                <div class="coupon-item">
                    <code>{{code}}</code>
                    <span>{{discount}}</span>
                </div>
                {{/each}}
            </div>
            {{/if}}
        </div>
    </div>
</script>

<?php /* Inline scripts removed - now loaded via wp_enqueue_script('convertybot-admin-conversations') */ ?>
</div>