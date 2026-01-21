/**
 * Admin Conversations JavaScript
 * Professional conversation history viewer with real-time updates, search, filter, and export functionality
 */

(function($) {
    'use strict';
    
    // Main conversation manager object
    window.convertyBotConversations = {
        // Configuration
        config: {
            currentPage: 1,
            perPage: 20,
            totalConversations: 0,
            totalPages: 0,
            currentConversationId: null,
            socket: null,
            filters: {
                search: '',
                status: '',
                dateFrom: '',
                dateTo: '',
                sort: 'date_desc'
            }
        },
        
        // Templates (compiled Handlebars)
        templates: {},
        
        // Initialize the conversation viewer
        init: function() {
            console.log('ConvertyBot Conversations starting initialization...');
            
            // Merge configuration from template
            if (window.convertyBotConversationsConfig) {
                console.log('Merging configuration from template:', window.convertyBotConversationsConfig);
                // Merge the config object with template config
                Object.assign(this, window.convertyBotConversationsConfig);
            }
            
            console.log('Final configuration:', this);
            
            // Verify required properties
            if (!this.ajaxurl || !this.nonce) {
                console.error('Missing required configuration: ajaxurl or nonce');
                this.showError('Configuration error: Missing AJAX settings');
                return;
            }
            
            this.compileTemplates();
            this.bindEvents();
            this.loadConversations();
            this.initRealTime();
            this.setupAutoRefresh();
            
            console.log('ConvertyBot Conversations initialized');
        },
        
        // Compile Handlebars templates
        compileTemplates: function() {
            if (typeof Handlebars !== 'undefined') {
                var conversationTemplate = $('#conversationTemplate').html();
                var messageTemplate = $('#messageTemplate').html();
                
                if (conversationTemplate) {
                    this.templates.conversation = Handlebars.compile(conversationTemplate);
                }
                
                if (messageTemplate) {
                    this.templates.message = Handlebars.compile(messageTemplate);
                }
                
                // Register Handlebars helpers
                this.registerHandlebarsHelpers();
            }
        },
        
        // Register custom Handlebars helpers
        registerHandlebarsHelpers: function() {
            if (typeof Handlebars === 'undefined') return;
            
            // Format timestamp helper
            Handlebars.registerHelper('formatTime', function(timestamp) {
                var date = new Date(timestamp);
                return date.toLocaleDateString() + ' ' + date.toLocaleTimeString();
            });
            
            // Time ago helper
            Handlebars.registerHelper('timeAgo', function(timestamp) {
                var now = new Date();
                var date = new Date(timestamp);
                var diff = now - date;
                var seconds = Math.floor(diff / 1000);
                var minutes = Math.floor(seconds / 60);
                var hours = Math.floor(minutes / 60);
                var days = Math.floor(hours / 24);
                
                if (days > 0) return days + ' days ago';
                if (hours > 0) return hours + ' hours ago';
                if (minutes > 0) return minutes + ' minutes ago';
                return 'Just now';
            });
            
            // Status label helper
            Handlebars.registerHelper('statusLabel', function(status) {
                var labels = {
                    'active': (convertyBotConversations.strings && convertyBotConversations.strings.status_active) || 'Active',
                    'ended': (convertyBotConversations.strings && convertyBotConversations.strings.status_ended) || 'Ended',
                    'abandoned': (convertyBotConversations.strings && convertyBotConversations.strings.status_abandoned) || 'Abandoned',
                    'transferred': (convertyBotConversations.strings && convertyBotConversations.strings.status_transferred) || 'Transferred'
                };
                return labels[status] || status;
            });
            
            // User avatar helper
            Handlebars.registerHelper('userAvatar', function(userEmail) {
                // Generate Gravatar URL
                var email = userEmail;
                
                // Handle different data formats
                if (typeof userEmail === 'object' && userEmail.email) {
                    email = userEmail.email;
                } else if (typeof userEmail === 'object' && userEmail.userEmail) {
                    email = userEmail.userEmail;
                }
                
                if (email && typeof email === 'string') {
                    var hash = this.md5(email.toLowerCase());
                    return 'https://www.gravatar.com/avatar/' + hash + '?s=32&d=identicon';
                }
                return 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzIiIGhlaWdodD0iMzIiIHZpZXdCb3g9IjAgMCAzMiAzMiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGNpcmNsZSBjeD0iMTYiIGN5PSIxNiIgcj0iMTYiIGZpbGw9IiNGM0Y0RjYiLz4KPGNpcmNsZSBjeD0iMTYiIGN5PSIxMiIgcj0iNiIgZmlsbD0iIzk3QTNCNCIvPgo8cGF0aCBkPSJNNCAyNkM0IDIwLjQ3NzIgOC40NzcyIDE2IDE0IDE2SDE4QzIzLjUyMjggMTYgMjggMjAuNDc3MiAyOCAyNlYzMkg0VjI2WiIgZmlsbD0iIzk3QTNBNCIvPgo8L3N2Zz4K';
            });
            
            // Debug helper to log data
            Handlebars.registerHelper('debug', function(data) {
                console.log('Handlebars debug:', data);
                return '';
            });
        },
        
        // Simple MD5 implementation for Gravatar
        md5: function(string) {
            // Simple hash function - in production use crypto-js or similar
            var hash = 0;
            if (string.length === 0) return hash.toString(16);
            for (var i = 0; i < string.length; i++) {
                var char = string.charCodeAt(i);
                hash = ((hash << 5) - hash) + char;
                hash = hash & hash;
            }
            return Math.abs(hash).toString(16);
        },
        
        // Bind all event handlers
        bindEvents: function() {
            var self = this;
            
            // Search functionality
            $('#conversationSearch').on('input', function() {
                clearTimeout(self.searchTimeout);
                self.searchTimeout = setTimeout(function() {
                    self.config.filters.search = $('#conversationSearch').val();
                    self.config.currentPage = 1;
                    self.loadConversations();
                }, 300);
            });
            
            $('.search-submit').on('click', function() {
                self.config.filters.search = $('#conversationSearch').val();
                self.config.currentPage = 1;
                self.loadConversations();
            });
            
            // Filter controls
            $('#statusFilter').on('change', function() {
                self.config.filters.status = $(this).val();
                self.config.currentPage = 1;
                self.loadConversations();
            });
            
            $('#dateFilter').on('change', function() {
                var value = $(this).val();
                if (value === 'custom') {
                    $('#customDateRange').show();
                } else {
                    $('#customDateRange').hide();
                    self.setDateFilter(value);
                }
            });
            
            $('#dateFrom, #dateTo').on('change', function() {
                self.config.filters.dateFrom = $('#dateFrom').val();
                self.config.filters.dateTo = $('#dateTo').val();
                self.config.currentPage = 1;
                self.loadConversations();
            });
            
            $('#sortFilter').on('change', function() {
                self.config.filters.sort = $(this).val();
                self.config.currentPage = 1;
                self.loadConversations();
            });
            
            $('#clearFilters').on('click', function() {
                self.clearAllFilters();
            });
            
            // Bulk actions
            $('#bulkAction').on('change', function() {
                var hasSelected = $('.conversation-select:checked').length > 0;
                $('#applyBulkAction').prop('disabled', !hasSelected);
            });
            
            $('#applyBulkAction').on('click', function() {
                self.applyBulkAction();
            });
            
            // Select all checkbox
            $(document).on('change', '.select-all-conversations', function() {
                $('.conversation-select').prop('checked', $(this).is(':checked'));
                $('#applyBulkAction').prop('disabled', $('.conversation-select:checked').length === 0);
            });
            
            // Individual conversation selection
            $(document).on('change', '.conversation-select', function() {
                var totalCheckboxes = $('.conversation-select').length;
                var checkedCheckboxes = $('.conversation-select:checked').length;
                
                $('.select-all-conversations').prop('checked', totalCheckboxes === checkedCheckboxes);
                $('#applyBulkAction').prop('disabled', checkedCheckboxes === 0);
            });
            
            // View conversation
            $(document).on('click', '.view-conversation', function() {
                var conversationId = $(this).data('conversation-id');
                self.viewConversation(conversationId);
            });
            
            // Quick note functionality
            $(document).on('click', '.add-note-quick', function() {
                var conversationId = $(this).data('conversation-id');
                self.showQuickNoteModal(conversationId);
            });
            
            // Quick tag functionality
            $(document).on('click', '.add-tag-quick', function() {
                var conversationId = $(this).data('conversation-id');
                self.showQuickTagModal(conversationId);
            });
            
            // Tag suggestion buttons
            $(document).on('click', '.tag-suggestion', function() {
                var tag = $(this).data('tag');
                var input = $(this).closest('.modal-body').find('input[type="text"]');
                var currentValue = input.val();
                
                if (currentValue) {
                    // Check if tag already exists
                    var tags = currentValue.split(',').map(function(t) { return t.trim(); });
                    if (tags.indexOf(tag) === -1) {
                        input.val(currentValue + ', ' + tag);
                    }
                } else {
                    input.val(tag);
                }
            });
            
            // Quick note modal events
            $('#closeQuickNoteModal, #cancelQuickNote').on('click', function() {
                self.hideQuickNoteModal();
            });
            
            $('#saveQuickNote').on('click', function() {
                self.saveQuickNote();
            });
            
            // Quick tag modal events
            $('#closeQuickTagModal, #cancelQuickTag').on('click', function() {
                self.hideQuickTagModal();
            });
            
            $('#saveQuickTag').on('click', function() {
                self.saveQuickTag();
            });
            
            // Back to list
            $('#backToList').on('click', function() {
                self.showConversationsList();
            });
            
            // Refresh button
            $('#refreshConversations').on('click', function() {
                self.loadConversations();
            });
            
            // Export functionality
            $('#exportAllConversations').on('click', function() {
                self.showExportModal([]);
            });
            
            $('#exportConversation').on('click', function() {
                if (self.config.currentConversationId) {
                    self.showExportModal([self.config.currentConversationId]);
                }
            });
            
            // Export modal events
            $('#closeExportModal, #cancelExport').on('click', function() {
                self.hideExportModal();
            });
            
            $('#startExport').on('click', function() {
                self.startExport();
            });
            
            // Admin notes
            $('#addNote').on('click', function() {
                self.showAddNoteForm();
            });
            
            $('#saveNote').on('click', function() {
                self.saveAdminNote();
            });
            
            $('#cancelNote').on('click', function() {
                self.hideAddNoteForm();
            });
            
            // Admin tags
            $('#addTag').on('click', function() {
                self.showAddTagForm();
            });
            
            $('#saveTag').on('click', function() {
                self.saveAdminTag();
            });
            
            $('#cancelTag').on('click', function() {
                self.hideAddTagForm();
            });
            
            // Inline buttons in conversation detail view
            $('#addNoteInline').on('click', function() {
                self.showAddNoteForm();
            });
            
            $('#addTagInline').on('click', function() {
                self.showAddTagForm();
            });
            
            // Pagination
            $(document).on('click', '.pagination-link', function(e) {
                e.preventDefault();
                var page = parseInt($(this).data('page'));
                console.log('📄 Pagination click:', {
                    clickedPage: page,
                    currentPage: self.config.currentPage,
                    element: $(this).text()
                });
                if (page && page !== self.config.currentPage) {
                    console.log('📄 Loading page:', page);
                    self.config.currentPage = page;
                    self.loadConversations();
                } else {
                    console.log('📄 Same page or invalid, not loading');
                }
            });
        },
        
        // Load conversations with current filters
        loadConversations: function() {
            var self = this;
            
            console.log('loadConversations called');
            console.log('Configuration check:', {
                hasConfig: !!convertyBotConversations,
                hasAjaxUrl: !!(convertyBotConversations && convertyBotConversations.ajaxurl),
                hasNonce: !!(convertyBotConversations && convertyBotConversations.nonce),
                config: convertyBotConversations,
                windowVars: Object.keys(window).filter(key => key.includes('ConvertyBot') || key.includes('convertyBot'))
            });
            
            // Check if essential configuration is available
            if (!convertyBotConversations || !convertyBotConversations.ajaxurl || !convertyBotConversations.nonce) {
                console.error('Configuration missing!', convertyBotConversations);
                console.error('Available window variables:', Object.keys(window).filter(key => key.toLowerCase().includes('convertybot')));
                self.showError('Configuration error: Missing required AJAX settings. Please check WordPress localization in admin.php');
                return;
            }
            
            // Show loading state and clear previous results
            var loadingSpinner = $('#conversationsList .loading-spinner');
            if (loadingSpinner.length === 0) {
                $('#conversationsList').prepend('<div class="loading-spinner"><span class="spinner is-active"></span> Loading conversations...</div>');
                loadingSpinner = $('#conversationsList .loading-spinner');
            }
            loadingSpinner.show();
            $('.conversation-item').remove();
            
            var data = {
                action: 'convertybot_load_conversations',
                nonce: convertyBotConversations.nonce,
                page: this.config.currentPage,
                per_page: this.config.perPage,
                search: this.config.filters.search,
                status: this.config.filters.status,
                date_from: this.config.filters.dateFrom,
                date_to: this.config.filters.dateTo,
                sort: this.config.filters.sort
            };
            
            console.log('Making AJAX request with data:', data);
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    console.log('🔍 AJAX response:', response);
                    console.log('🔍 Response keys:', Object.keys(response));
                    $('#conversationsList .loading-spinner').hide();
                    
                    if (response.success) {
                        var dataToRender = response.data || response;
                        console.log('🔍 Passing to renderConversations:', dataToRender);
                        self.renderConversations(dataToRender);
                        
                        var paginationData = response.data?.pagination || response.pagination;
                        var totalData = response.data?.total || response.total;
                        if (paginationData) self.updatePagination(paginationData);
                        if (totalData) self.updateConversationCount(totalData);
                    } else {
                        self.showError((response && response.data && response.data.error) || 'An error occurred');
                    }
                })
                .fail(function(xhr, status, error) {
                    console.error('AJAX request failed:', {
                        status: status,
                        error: error,
                        responseText: xhr.responseText,
                        xhr: xhr
                    });
                    $('#conversationsList .loading-spinner').hide();
                    self.showError('AJAX Error: ' + error + ' (Status: ' + status + ')');
                });
        },
        
        // Render conversations list
        renderConversations: function(data) {
            var self = this;
            var container = $('#conversationsList');
            container.empty();
            
            console.log('🔍 renderConversations data:', data);
            console.log('🔍 Data keys:', data ? Object.keys(data) : 'N/A');
            
            var conversations = [];
            if (data && data.conversations) {
                conversations = data.conversations;
                console.log('✅ Found conversations in data.conversations');
            } else if (data && data.data && data.data.conversations) {
                conversations = data.data.conversations;
                console.log('✅ Found conversations in data.data.conversations');
            } else if (Array.isArray(data)) {
                conversations = data;
                console.log('✅ Data is directly an array');
            } else {
                console.log('❌ No conversations found');
                console.log('🔍 Full data:', JSON.stringify(data, null, 2));
            }
            
            console.log('📊 Conversations count:', conversations.length);
            console.log('📊 Is array:', Array.isArray(conversations));
            
            if (!Array.isArray(conversations) || conversations.length === 0) {
                container.append('<div class="no-conversations"><p>No conversations found</p></div>');
                return;
            }
            
            conversations.forEach(function(conversation, index) {
                console.log('🔍 Conversation', index + 1, ':', conversation);
                console.log('📋 Keys:', Object.keys(conversation));
                console.log('📋 Metadata:', conversation.metadata);
                console.log('📋 Tags:', conversation.tags);
                console.log('📋 Notes:', conversation.adminNotes);
                
                var tags = [];
                var notes = [];
                
                if (conversation.metadata?.tags) {
                    tags = conversation.metadata.tags;
                    console.log('✅ Tags from metadata:', tags);
                }
                if (conversation.metadata?.adminNotes) {
                    notes = conversation.metadata.adminNotes;
                    console.log('✅ Notes from metadata:', notes);
                }
                if (conversation.tags && tags.length === 0) {
                    tags = conversation.tags;
                    console.log('✅ Tags from root:', tags);
                }
                if (conversation.adminNotes && notes.length === 0) {
                    notes = conversation.adminNotes;
                    console.log('✅ Notes from root:', notes);
                }
                
                console.log('🏷️ Final tags:', tags);
                console.log('📝 Final notes:', notes);

                // CRITICAL FIX: Use pre-computed values from PHP if available, fallback to JS calculation
                // PHP now sends statusLabel and timeAgo pre-computed to avoid any JS conversion issues
                var duration = self.formatDuration(conversation.duration || 0);

                // Use PHP pre-computed timeAgo, fallback to JS calculation
                var timeAgo = conversation.timeAgo || self.formatTimeAgo(conversation.startedAt || conversation.createdAt || conversation.updatedAt);

                // Use PHP pre-computed status (guaranteed string), fallback to JS extraction
                var status = 'active';
                if (typeof conversation.status === 'string') {
                    status = conversation.status;
                } else if (typeof conversation.status === 'object' && conversation.status !== null) {
                    status = conversation.status.value || conversation.status.type || conversation.status.state || 'active';
                }

                // Use PHP pre-computed statusLabel, fallback to JS calculation
                var statusLabel = conversation.statusLabel || self.getStatusLabel(status);

                // Debug: Log what we received from PHP
                console.log('🔍 PHP pre-computed values:', {
                    phpTimeAgo: conversation.timeAgo,
                    phpStatus: conversation.status,
                    phpStatusLabel: conversation.statusLabel,
                    finalTimeAgo: timeAgo,
                    finalStatus: status,
                    finalStatusLabel: statusLabel
                });

                // ✅ FIX: Extract user info - check ALL possible paths for name AND email
                var userName = conversation.userName || conversation.userInfo?.userName || conversation.user?.name || conversation.user?.userName || null;
                // ✅ CRITICAL FIX: Check ALL possible email paths
                var userEmail = conversation.userEmail || conversation.userInfo?.userEmail || conversation.userInfo?.email || conversation.user?.email || conversation.email || null;
                var userId = conversation.userId || null;

                // 🔍 DEBUG: Log extraction
                console.log('🔍 List User Info:', { userName, userEmail, userId, raw: conversation });

                // Build display name: prefer actual name, fallback to email, then userId, then Anonymous
                var displayName = userName;
                if (!displayName && userEmail && userEmail.trim() !== '' && userEmail !== 'anonymous') {
                    displayName = userEmail;
                } else if (!displayName && userId) {
                    if (typeof userId === 'string' && userId.startsWith('user_')) {
                        displayName = 'WordPress User #' + userId.replace('user_', '');
                    } else if (typeof userId === 'string' && userId.startsWith('guest_')) {
                        displayName = 'Guest: ' + userId.substring(0, 15) + '...';
                    } else {
                        displayName = userId;
                    }
                } else if (!displayName) {
                    displayName = 'Anonymous';
                }

                var templateData = {
                    id: conversation.id,
                    // ✅ FIX: Include both userName and userEmail in templateData
                    userName: userName,
                    userEmail: userEmail,
                    userDisplayName: displayName,
                    userId: userId,
                    duration: duration,
                    // IMPORTANT: Use different names than Handlebars helpers to avoid conflicts!
                    // Handlebars has helpers named 'timeAgo' and 'statusLabel' which override variables
                    timeAgoText: timeAgo,
                    status: status,
                    statusText: statusLabel,
                    messageCount: conversation.messageCount || 0,
                    userIP: conversation.userInfo?.ip || conversation.user?.ip || '',
                    userAvatar: self.getUserAvatar(conversation.userEmail || conversation.user?.email || conversation.userId),
                    tags: tags,
                    notes: notes,
                    lastMessage: typeof conversation.lastMessage === 'string' ? conversation.lastMessage : (conversation.lastMessage?.content || ''),
                    productsCount: Array.isArray(conversation.products) ? conversation.products.length : 0,
                    couponsCount: Array.isArray(conversation.coupons) ? conversation.coupons.length : 0
                };

                console.log('🎨 Final template data:', templateData);

                try {
                    var html;
                    if (self.templates.conversation) {
                        console.log('📝 Using Handlebars template');
                        html = self.templates.conversation(templateData);
                    } else {
                        console.log('📝 Using fallback generateConversationHTML');
                        html = self.generateConversationHTML(templateData);
                    }
                    console.log('📄 Generated HTML preview:', html.substring(0, 500));
                    container.append(html);
                    console.log('✅ Conversation rendered');
                } catch (error) {
                    console.error('❌ Render error:', error);
                    container.append('<div class="conversation-error">Error rendering conversation</div>');
                }
            });
        },
        
        // View individual conversation
        viewConversation: function(conversationId) {
            var self = this;
            
            this.config.currentConversationId = conversationId;
            
            // Show conversation viewer
            $('.conversations-list').hide();
            $('#conversationViewer').show();
            
            // Show loading
            $('#conversationViewer .messages-loading').show();
            $('#messagesContainer').empty();
            
            var data = {
                action: 'convertybot_load_conversation',
                nonce: convertyBotConversations.nonce,
                conversation_id: conversationId
            };
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    $('#conversationViewer .messages-loading').hide();
                    
                    console.log('🌐 Conversation loaded - Messages:', response.data && response.data.messages ? response.data.messages.length : 0);
                    
                    if (response.success) {
                        self.renderConversationDetails(response.data);
                    } else {
                        console.error('❌ AJAX Response failed:', response);
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'An error occurred loading conversation');
                    }
                })
                .fail(function() {
                    $('#conversationViewer .messages-loading').hide();
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'An error occurred loading conversation details');
                });
        },
        
        // Render conversation details and messages
        renderConversationDetails: function(data) {
            var self = this;
            console.log('🔍 renderConversationDetails data:', data);
            
            var sessionData = data.session || data;
            console.log('📋 Session data:', sessionData);
            console.log('📋 Data keys:', Object.keys(data));
            
            var notes = [];
            var tags = [];
            
            // Check all possible locations for tags and notes
            console.log('🔍 Checking for notes and tags in data structure...');
            console.log('🔍 data.adminNotes:', data.adminNotes);
            console.log('🔍 data.tags:', data.tags);
            console.log('🔍 data.metadata:', data.metadata);
            console.log('🔍 sessionData.metadata:', sessionData?.metadata);
            
            if (data.adminNotes && Array.isArray(data.adminNotes)) {
                notes = data.adminNotes;
                console.log('✅ Notes from data.adminNotes:', notes);
            }
            
            if (data.tags && Array.isArray(data.tags)) {
                tags = data.tags;
                console.log('✅ Tags from data.tags:', tags);
            }
            
            if (data.metadata?.adminNotes && notes.length === 0) {
                notes = data.metadata.adminNotes;
                console.log('✅ Notes from data.metadata:', notes);
            }
            
            if (data.metadata?.tags && tags.length === 0) {
                tags = data.metadata.tags;
                console.log('✅ Tags from data.metadata:', tags);
            }
            
            if (sessionData?.metadata?.adminNotes && notes.length === 0) {
                notes = sessionData.metadata.adminNotes;
                console.log('✅ Notes from sessionData.metadata:', notes);
            }
            
            if (sessionData?.metadata?.tags && tags.length === 0) {
                tags = sessionData.metadata.tags;
                console.log('✅ Tags from sessionData.metadata:', tags);
            }
            
            console.log('🏷️ Final tags:', tags);
            console.log('📝 Final notes:', notes);
            
            // Render conversation info
            var metaHtml = '';
            metaHtml += '<div class="meta-item"><strong>Session ID:</strong> ' + (sessionData.id || data.id) + '</div>';

            // ✅ FIX: Extract all user info - check ALL possible paths in the data structure
            var firstName = sessionData.firstName || sessionData.userInfo?.firstName || sessionData.user?.firstName || data.firstName || data.user?.firstName || null;
            var lastName = sessionData.lastName || sessionData.userInfo?.lastName || sessionData.user?.lastName || data.lastName || data.user?.lastName || null;
            // ✅ ENHANCED FIX: Check ALL possible name paths including display_name, user_login from WordPress
            var userName = sessionData.userName || sessionData.userInfo?.userName || sessionData.userInfo?.display_name || sessionData.userInfo?.user_login || sessionData.user?.name || sessionData.user?.displayName || data.userName || data.user?.name || data.session?.userInfo?.userName || data.session?.userInfo?.display_name || null;
            // ✅ CRITICAL FIX: Check ALL possible email paths including data.user.email
            var userEmail = sessionData.userEmail || sessionData.userInfo?.userEmail || sessionData.userInfo?.email || sessionData.user?.email || data.userEmail || data.user?.email || data.email || data.session?.userInfo?.userEmail || null;
            var userId = sessionData.userId || data.userId || null;
            var wpUserId = (userId && typeof userId === 'string' && userId.startsWith('user_')) ? userId.replace('user_', '') : null;
            var isGuest = userId && typeof userId === 'string' && userId.startsWith('guest_');

            // ✅ NEW FIX: Also check for wpUserId in userInfo (might be stored there after migration)
            if (!wpUserId && sessionData.userInfo?.wpUserId) {
                wpUserId = String(sessionData.userInfo.wpUserId);
            }

            // 🔍 DEBUG: Log all extracted values
            console.log('🔍 User Info Extraction:', {
                firstName: firstName,
                lastName: lastName,
                userName: userName,
                userEmail: userEmail,
                userId: userId,
                wpUserId: wpUserId,
                isGuest: isGuest,
                rawSessionData: sessionData,
                rawData: data
            });

            // ✅ FIX: Build display name with priority: firstName+lastName → userName → email
            var displayName = null;
            if (firstName && lastName) {
                displayName = firstName + ' ' + lastName;
            } else if (firstName) {
                displayName = firstName;
            } else if (lastName) {
                displayName = lastName;
            } else if (userName) {
                displayName = userName;
            }

            // ✅ CRITICAL FIX: If no displayName, ALWAYS use email as fallback before showing Anonymous
            // The issue was that userEmail was sometimes not being detected due to nested data structures
            var userNameElementId = 'conv-user-name-' + (sessionData.id || data.id);
            if (displayName) {
                metaHtml += '<div class="meta-item" id="' + userNameElementId + '"><strong>👤 Name:</strong> ' + displayName + '</div>';
            } else if (userEmail && userEmail.trim() !== '' && userEmail !== 'anonymous') {
                // Use email as identifier when no name is available
                metaHtml += '<div class="meta-item" id="' + userNameElementId + '"><strong>👤 User:</strong> ' + userEmail + '</div>';
            } else if (wpUserId) {
                metaHtml += '<div class="meta-item" id="' + userNameElementId + '"><strong>👤 User:</strong> <span class="loading-user-info">Loading...</span></div>';
            } else if (isGuest) {
                metaHtml += '<div class="meta-item" id="' + userNameElementId + '"><strong>👤 Visitor:</strong> Guest</div>';
            } else {
                metaHtml += '<div class="meta-item" id="' + userNameElementId + '"><strong>👤 Visitor:</strong> Anonymous</div>';
            }

            // ✅ NEW: If we have wpUserId but no displayName, fetch user info from WordPress
            var shouldFetchUserInfo = !displayName && wpUserId;

            // Show Email separately (always show if available and different from display name)
            if (userEmail && userEmail.trim() !== '' && userEmail !== 'anonymous') {
                metaHtml += '<div class="meta-item"><strong>📧 Email:</strong> ' + userEmail + '</div>';
            }

            // Show WordPress User ID if registered user
            if (wpUserId) {
                metaHtml += '<div class="meta-item"><strong>🆔 WordPress ID:</strong> ' + wpUserId + '</div>';
            } else if (isGuest) {
                metaHtml += '<div class="meta-item"><strong>🆔 Guest ID:</strong> <code>' + userId.substring(0, 20) + '...</code></div>';
            }
            metaHtml += '<div class="meta-item"><strong>Status:</strong> ' + (sessionData.status || 'active') + '</div>';
            metaHtml += '<div class="meta-item"><strong>Started:</strong> ' + self.formatDateTime(sessionData.startedAt || sessionData.createdAt) + '</div>';
            metaHtml += '<div class="meta-item"><strong>Duration:</strong> ' + self.formatDuration(sessionData.duration || 0) + '</div>';
            if (sessionData.userInfo?.ip || sessionData.user?.ip) {
                metaHtml += '<div class="meta-item"><strong>IP:</strong> ' + (sessionData.userInfo?.ip || sessionData.user?.ip) + '</div>';
            }

            // ✅ NEW: Show conversion date when visitor became authenticated client
            var migratedFrom = sessionData.userInfo?.migratedFrom || sessionData.migratedFromGuestId;
            var migratedAt = sessionData.userInfo?.migratedAt || sessionData.migratedAt;
            if (migratedFrom && migratedAt) {
                metaHtml += '<div class="meta-item conversion-highlight"><strong>📅 Became Client:</strong> ' + self.formatDateTime(migratedAt) + '</div>';
                metaHtml += '<div class="meta-item"><strong>Previous Guest ID:</strong> <code>' + migratedFrom.substring(0, 20) + '...</code></div>';
            } else if (migratedFrom) {
                metaHtml += '<div class="meta-item"><strong>Converted from:</strong> <code>' + migratedFrom.substring(0, 20) + '...</code></div>';
            }

            $('#conversationMeta').html(metaHtml);

            // ✅ NEW: Fetch WordPress user info if we have wpUserId but no displayName
            if (shouldFetchUserInfo && wpUserId) {
                console.log('🔄 Fetching WordPress user info for wpUserId:', wpUserId);
                $.ajax({
                    url: convertyBotConversations.ajax_url,
                    type: 'GET',
                    data: {
                        action: 'convertybot_get_wp_user_info',
                        wpUserId: wpUserId
                    },
                    success: function(response) {
                        console.log('✅ WordPress user info response:', response);
                        if (response.success && response.data) {
                            var fetchedName = response.data.displayName || response.data.userName || response.data.userLogin;
                            var fetchedEmail = response.data.userEmail;
                            if (fetchedName) {
                                var $nameElement = $('#' + userNameElementId);
                                $nameElement.html('<strong>👤 Name:</strong> ' + fetchedName);
                                console.log('✅ Updated user name display to:', fetchedName);
                            }
                        }
                    },
                    error: function(xhr, status, error) {
                        console.log('⚠️ Failed to fetch WordPress user info:', error);
                        // Keep showing "WordPress User #X" as fallback
                        var $nameElement = $('#' + userNameElementId);
                        $nameElement.html('<strong>👤 User:</strong> WordPress User #' + wpUserId);
                    }
                });
            }

            var messagesContainer = $('#messagesContainer');
            messagesContainer.empty();
            
            console.log('🔍 Messages count:', data.messages ? data.messages.length : 0);
            
            if (data.messages && data.messages.length > 0) {
                data.messages.sort(function(a, b) {
                    var dateA = new Date(a.createdAt || a.timestamp);
                    var dateB = new Date(b.createdAt || b.timestamp);
                    return dateA - dateB;
                });
                
                // ✅ FIX: Get actual user name for message author label (checking userInfo)
                var userAuthorLabel = 'User';
                var authorName = sessionData.userName || sessionData.userInfo?.userName || sessionData.user?.name;
                if (authorName) {
                    userAuthorLabel = authorName;
                } else if (sessionData.userId && sessionData.userId.startsWith('user_')) {
                    userAuthorLabel = 'User #' + sessionData.userId.replace('user_', '');
                } else if (sessionData.userId && sessionData.userId.startsWith('guest_')) {
                    userAuthorLabel = 'Guest';
                }

                data.messages.forEach(function(message, index) {
                    var templateData = {
                        id: message.id,
                        messageType: message.isBot ? 'bot-message' : 'user-message',
                        avatar: message.isBot ?
                            'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzIiIGhlaWdodD0iMzIiIHZpZXdCb3g9IjAgMCAzMiAzMiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGNpcmNsZSBjeD0iMTYiIGN5PSIxNiIgcj0iMTYiIGZpbGw9IiM2MzY2RjEiLz4KPHBhdGggZD0iTTEyIDEySDIwVjE0SDEyVjEyWk0xMiAxNkgyMFYxOEgxMlYxNlpNMTIgMjBIMThWMjJIMTJWMjBaIiBmaWxsPSJ3aGl0ZSIvPgo8L3N2Zz4K' :
                            self.getUserAvatar(sessionData.userEmail || sessionData.userId || sessionData.user?.email),
                        author: message.isBot ?
                            (convertyBotConversations.strings && convertyBotConversations.strings.ai_assistant ? convertyBotConversations.strings.ai_assistant : 'AI Assistant') :
                            userAuthorLabel,
                        timestamp: self.formatDateTime(message.createdAt),
                        content: self.formatMessageContent(message.content),
                        readReceipt: message.readReceipt || false,
                        reactions: message.reactions || [],
                        products: message.products || [],
                        coupons: message.coupons || []
                    };
                    
                    try {
                        var html;
                        if (self.templates.message) {
                            html = self.templates.message(templateData);
                        } else {
                            html = self.generateMessageHTML(templateData);
                        }
                        messagesContainer.append(html);
                    } catch (error) {
                        console.error('❌ Message render error:', error);
                        messagesContainer.append('<div class="message-error">Error rendering message</div>');
                    }
                });
                
                messagesContainer.scrollTop(messagesContainer[0].scrollHeight);
            }
            
            this.renderAdminNotes(notes, tags);
        },
        
        renderAdminNotes: function(notes, tags) {
            var self = this;
            console.log('🔍 renderAdminNotes - Notes:', notes, 'Tags:', tags);
            
            var container = $('#notesContainer');
            container.empty();
            
            if (tags && tags.length > 0) {
                console.log('🏷️ Rendering tags:', tags);
                var tagsHtml = '<div class="tags-section" style="background: #f0f8ff; padding: 15px; border-radius: 5px; margin: 10px 0; border-left: 4px solid #0066cc;">';
                tagsHtml += '<h4 style="margin: 0 0 10px 0; color: #0066cc;">🏷️ Tags (' + tags.length + ')</h4>';
                tagsHtml += '<div class="tags-list" style="display: flex; flex-wrap: wrap; gap: 5px;">';
                tags.forEach(function(tag) {
                    tagsHtml += '<span class="tag" style="background: #0066cc; color: white; padding: 4px 8px; border-radius: 12px; font-size: 12px; display: inline-block;">' + tag + '</span>';
                });
                tagsHtml += '</div></div>';
                container.append(tagsHtml);
            }
            
            if (notes && notes.length > 0) {
                console.log('📝 Rendering notes:', notes);
                var notesHtml = '<div class="notes-section" style="background: #f9f9f9; padding: 15px; border-radius: 5px; margin: 10px 0; border-left: 4px solid #0073aa;">';
                notesHtml += '<h4 style="margin: 0 0 10px 0; color: #0073aa;">📝 Admin Notes (' + notes.length + ')</h4>';
                notes.forEach(function(note, index) {
                    console.log('📝 Rendering note ' + (index + 1) + ':', note);
                    notesHtml += '<div class="note-item" style="background: white; padding: 10px; margin: 8px 0; border-radius: 3px; border: 1px solid #ddd;">';
                    notesHtml += '<div class="note-header" style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 5px; font-size: 12px; color: #666;">';
                    // Format the author name to be more readable
                    var authorName = self.formatAuthorName(note.createdBy);
                    notesHtml += '<span class="note-author" style="font-weight: bold;">👤 ' + authorName + '</span>';
                    notesHtml += '<span class="note-time">🕒 ' + self.formatDateTime(note.createdAt) + '</span>';
                    if (note.priority) {
                        var priorityColors = {
                            'low': '#28a745',
                            'medium': '#ffc107',
                            'high': '#fd7e14',
                            'urgent': '#dc3545'
                        };
                        var priorityIcons = {
                            'low': '🟢',
                            'medium': '🟡',
                            'high': '🟠',
                            'urgent': '🔴'
                        };
                        var color = priorityColors[note.priority] || '#ffc107';
                        var icon = priorityIcons[note.priority] || '🟡';
                        notesHtml += '<span class="note-priority priority-' + note.priority + '" style="background: ' + color + '; color: white; padding: 4px 8px; border-radius: 12px; font-size: 11px; font-weight: bold; display: inline-flex; align-items: center; gap: 4px;">' + icon + ' ' + note.priority.toUpperCase() + '</span>';
                    }
                    notesHtml += '</div>';
                    notesHtml += '<div class="note-content" style="color: #333; line-height: 1.4;">' + note.text + '</div>';
                    notesHtml += '</div>';
                });
                notesHtml += '</div>';
                container.append(notesHtml);
            } else {
                console.log('📝 No notes to display');
                container.append('<div class="no-notes" style="text-align: center; padding: 20px; color: #666; background: #f9f9f9; border-radius: 5px;"><p>📝 No admin notes yet.</p></div>');
            }
        },
        
        // Show conversation list
        showConversationsList: function() {
            $('#conversationViewer').hide();
            $('.conversations-list').show();
            this.config.currentConversationId = null;
        },
        
        // Show export modal
        showExportModal: function(conversationIds) {
            this.exportConversationIds = conversationIds;
            $('#exportModal').show();
        },
        
        // Hide export modal
        hideExportModal: function() {
            $('#exportModal').hide();
            this.exportConversationIds = [];
        },
        
        // Start export process
        startExport: function() {
            var self = this;
            var format = $('input[name="exportFormat"]:checked').val();
            var conversationIds = [];
            var exportAll = false;

            // If exportConversationIds has values, use those
            if (this.exportConversationIds && this.exportConversationIds.length > 0) {
                conversationIds = this.exportConversationIds;
            }
            // Otherwise check for selected checkboxes
            else if ($('.conversation-select:checked').length > 0) {
                conversationIds = $('.conversation-select:checked').map(function() { return $(this).val(); }).get();
            }
            // If "Export All" was clicked (empty array passed), set export_all flag
            else {
                // Export all conversations from backend, not just visible ones
                exportAll = true;
                console.log('📤 Export All mode - will fetch all conversations from server');
            }

            if (!exportAll && conversationIds.length === 0) {
                alert('No conversations selected. Please select conversations to export or use Export All.');
                return;
            }

            var includeOptions = {};
            $('input[name^="include"]').each(function() {
                var name = $(this).attr('name').replace('include', '').toLowerCase();
                includeOptions[name] = $(this).is(':checked');
            });

            $('#startExport').prop('disabled', true).text('Exporting...');

            var data = {
                action: 'convertybot_export_conversations',
                nonce: convertyBotConversations.nonce,
                format: format,
                conversation_ids: conversationIds,
                export_all: exportAll ? 'true' : 'false',
                include_messages: includeOptions.messages,
                include_reactions: includeOptions.reactions,
                include_metadata: includeOptions.metadata,
                include_products: includeOptions.products,
                include_coupons: includeOptions.coupons,
                include_notes: includeOptions.notes
            };

            console.log('📤 Export request data:', data);

            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    console.log('📥 Export response:', response);
                    console.log('📥 Export response.data:', response.data);
                    console.log('📥 Export response.data.conversations:', response.data ? response.data.conversations : 'N/A');

                    if (response.success && response.data) {
                        // Create download from the received data
                        var exportData = response.data;
                        var filename, content, mimeType;

                        console.log('📦 Export data object:', exportData);
                        console.log('📦 Has conversations?', !!exportData.conversations);
                        console.log('📦 Conversations count:', exportData.conversations ? exportData.conversations.length : 0);

                        if (exportData.downloadUrl) {
                            // If backend provides a download URL, use it
                            console.log('🔗 Using download URL:', exportData.downloadUrl);
                            window.open(exportData.downloadUrl, '_blank');
                        } else if (exportData.conversations && exportData.conversations.length > 0) {
                            // Create file from data
                            var formatType = exportData.format || format;
                            var timestamp = new Date().toISOString().slice(0, 10);

                            console.log('📝 Creating file with format:', formatType);

                            if (formatType === 'json') {
                                content = JSON.stringify(exportData.conversations, null, 2);
                                mimeType = 'application/json';
                                filename = 'conversations-export-' + timestamp + '.json';
                            } else if (formatType === 'csv') {
                                content = self.convertToCSV(exportData.conversations);
                                mimeType = 'text/csv';
                                filename = 'conversations-export-' + timestamp + '.csv';
                            } else if (formatType === 'excel') {
                                // For Excel, we'll use CSV as a fallback since xlsx needs a library
                                content = self.convertToCSV(exportData.conversations);
                                mimeType = 'text/csv';
                                filename = 'conversations-export-' + timestamp + '.csv';
                            } else {
                                content = JSON.stringify(exportData.conversations, null, 2);
                                mimeType = 'application/json';
                                filename = 'conversations-export-' + timestamp + '.json';
                            }

                            console.log('📁 File details:', { filename: filename, mimeType: mimeType, contentLength: content.length });

                            // Trigger download
                            try {
                                var blob = new Blob([content], { type: mimeType + ';charset=utf-8' });
                                var url = URL.createObjectURL(blob);
                                var link = document.createElement('a');
                                link.href = url;
                                link.download = filename;
                                link.style.display = 'none';
                                document.body.appendChild(link);
                                console.log('📥 Triggering download...');
                                link.click();

                                // Small delay before cleanup
                                setTimeout(function() {
                                    document.body.removeChild(link);
                                    URL.revokeObjectURL(url);
                                    console.log('✅ Download triggered successfully');
                                }, 100);
                            } catch (downloadError) {
                                console.error('❌ Download error:', downloadError);
                                self.showError('Failed to create download: ' + downloadError.message);
                                return;
                            }
                        } else {
                            console.warn('⚠️ No conversations in export data');
                            self.showError('No conversations data received from server');
                            return;
                        }

                        self.showSuccess((convertyBotConversations.strings && convertyBotConversations.strings.export_success) || 'Export completed successfully! Downloaded ' + (exportData.count || conversationIds.length) + ' conversations.');
                        self.hideExportModal();
                    } else {
                        console.error('❌ Export failed:', response);
                        self.showError((response && response.data) || (convertyBotConversations.strings && convertyBotConversations.strings.export_error) || 'Export failed');
                    }
                })
                .fail(function(xhr, status, error) {
                    console.error('❌ Export AJAX failed:', status, error);
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.export_error) || 'Export failed: ' + error);
                })
                .always(function() {
                    $('#startExport').prop('disabled', false).text('Export');
                });
        },
        
        // Apply bulk action
        applyBulkAction: function() {
            var action = $('#bulkAction').val();
            var selectedIds = $('.conversation-select:checked').map(function() { return $(this).val(); }).get();
            
            if (!action || selectedIds.length === 0) {
                return;
            }
            
            switch (action) {
                case 'export_selected':
                    this.showExportModal(selectedIds);
                    break;
                case 'delete_selected':
                    this.deleteConversations(selectedIds);
                    break;
                case 'mark_resolved':
                    this.updateConversationStatus(selectedIds, 'resolved');
                    break;
                case 'add_tag':
                    var tag = prompt('Enter tag name:');
                    if (tag) {
                        this.addTagToConversations(selectedIds, tag);
                    }
                    break;
            }
        },
        
        // Delete conversations
        deleteConversations: function(conversationIds) {
            var self = this;
            
            if (!confirm((convertyBotConversations.strings && convertyBotConversations.strings.confirm_delete) || 'Are you sure you want to delete the selected conversations?')) {
                return;
            }
            
            var data = {
                action: 'convertybot_delete_conversations',
                nonce: convertyBotConversations.nonce,
                conversation_ids: conversationIds
            };
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success) {
                        self.showSuccess((convertyBotConversations.strings && convertyBotConversations.strings.conversations_deleted) || 'Conversations deleted successfully');
                        self.loadConversations();
                    } else {
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Delete failed');
                    }
                })
                .fail(function() {
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Delete failed');
                });
        },
        
        // Update conversation status
        updateConversationStatus: function(conversationIds, status) {
            var self = this;
            
            var data = {
                action: 'convertybot_update_conversation_status',
                nonce: convertyBotConversations.nonce,
                conversation_ids: conversationIds,
                status: status
            };
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success) {
                        self.showSuccess('Conversations updated successfully.');
                        self.loadConversations();
                    } else {
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Update failed');
                    }
                })
                .fail(function() {
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Update failed');
                });
        },
        
        // Add tags to conversations
        addTagToConversations: function(conversationIds, tag) {
            var self = this;
            
            if (!tag || !tag.trim()) {
                self.showError('Please enter a valid tag name.');
                return;
            }
            
            var data = {
                action: 'convertybot_add_conversation_tag',
                nonce: convertyBotConversations.nonce,
                conversation_ids: conversationIds,
                tag: tag.trim()
            };
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success) {
                        self.showSuccess('Tag "' + tag + '" added to ' + conversationIds.length + ' conversation(s).');
                        self.loadConversations();
                    } else {
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Failed to add tag');
                    }
                })
                .fail(function() {
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Failed to add tag');
                });
        },
        
        // Show add note form
        showAddNoteForm: function() {
            $('#addNoteForm').show();
            $('#noteText').focus();
        },
        
        // Hide add note form
        hideAddNoteForm: function() {
            $('#addNoteForm').hide();
            $('#noteText').val('');
            $('#noteTags').val('');
        },
        
        // Show add tag form
        showAddTagForm: function() {
            $('#addTagForm').show();
            $('#tagInput').focus();
        },
        
        // Hide add tag form
        hideAddTagForm: function() {
            $('#addTagForm').hide();
            $('#tagInput').val('');
        },
        
        // Show quick note modal
        showQuickNoteModal: function(conversationId) {
            this.config.currentConversationId = conversationId;
            $('#quickNoteText').val('');
            $('#quickNoteTags').val('');
            $('#quickNoteModal').show();
        },
        
        // Hide quick note modal
        hideQuickNoteModal: function() {
            $('#quickNoteModal').hide();
            $('#quickNoteText').val('');
            $('#quickNoteTags').val('');
        },
        
        // Show quick tag modal
        showQuickTagModal: function(conversationId) {
            this.config.currentConversationId = conversationId;
            $('#quickTagInput').val('');
            
            // Load current tags for this conversation
            this.loadCurrentTags(conversationId);
            
            $('#quickTagModal').show();
        },
        
        // Hide quick tag modal
        hideQuickTagModal: function() {
            $('#quickTagModal').hide();
            $('#quickTagInput').val('');
            $('#currentTagsList').empty();
        },
        
        // Load current tags for a conversation
        loadCurrentTags: function(conversationId) {
            var self = this;
            
            var data = {
                action: 'convertybot_get_conversation_tags',
                nonce: convertyBotConversations.nonce,
                conversation_id: conversationId
            };
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success && response.data.tags) {
                        self.displayCurrentTags(response.data.tags);
                    }
                })
                .fail(function() {
                    console.warn('Failed to load current tags');
                });
        },
        
        // Display current tags
        displayCurrentTags: function(tags) {
            var container = $('#currentTagsList');
            container.empty();
            
            if (tags && tags.length > 0) {
                tags.forEach(function(tag) {
                    container.append('<span class="current-tag">' + tag + '</span>');
                });
            } else {
                container.append('<span class="no-tags">No tags yet</span>');
            }
        },
        
        // Save quick note
        saveQuickNote: function() {
            var self = this;
            var noteText = $('#quickNoteText').val().trim();
            var tags = $('#quickNoteTags').val().trim();
            var priority = $('#quickNotePriority').val();
            
            if (!noteText) {
                alert('Please enter a note.');
                return;
            }
            
            var data = {
                action: 'convertybot_save_note',
                nonce: convertyBotConversations.nonce,
                conversation_id: this.config.currentConversationId,
                note_text: noteText,
                tags: tags,
                priority: priority
            };
            
            console.log('📤 Quick note data:', data);
            $('#saveQuickNote').prop('disabled', true).text('Saving...');
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success) {
                        self.showSuccess((convertyBotConversations.strings && convertyBotConversations.strings.note_saved) || 'Note saved successfully');
                        self.hideQuickNoteModal();
                        self.loadConversations(); // Refresh the list
                    } else {
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Save note failed');
                    }
                })
                .fail(function() {
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Save note failed');
                })
                .always(function() {
                    $('#saveQuickNote').prop('disabled', false).text('Save Note');
                });
        },
        
        // Save quick tag
        saveQuickTag: function() {
            var self = this;
            var tags = $('#quickTagInput').val().trim();
            
            if (!tags) {
                alert('Please enter at least one tag.');
                return;
            }
            
            var data = {
                action: 'convertybot_save_tags',
                nonce: convertyBotConversations.nonce,
                conversation_id: this.config.currentConversationId,
                tags: tags
            };
            
            $('#saveQuickTag').prop('disabled', true).text('Saving...');
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    if (response.success) {
                        self.showSuccess('Tags saved successfully');
                        self.hideQuickTagModal();
                        self.loadConversations(); // Refresh the list
                    } else {
                        self.showError((response && response.data && response.data.error) || 'Save tags failed');
                    }
                })
                .fail(function() {
                    self.showError('Save tags failed');
                })
                .always(function() {
                    $('#saveQuickTag').prop('disabled', false).text('Save Tags');
                });
        },
        
        // Save admin note
        saveAdminNote: function() {
            var self = this;
            var noteText = $('#noteText').val().trim();
            var tags = $('#noteTags').val().trim();
            var priority = $('#notePriority').val();
            
            if (!noteText) {
                alert('Please enter a note.');
                return;
            }
            
            var data = {
                action: 'convertybot_save_note',
                nonce: convertyBotConversations.nonce,
                conversation_id: this.config.currentConversationId,
                note_text: noteText,
                tags: tags,
                priority: priority
            };
            
            $('#saveNote').prop('disabled', true).text('Saving...');
            
            console.log('📤 Sending note data:', data);
            console.log('📤 AJAX URL:', convertyBotConversations.ajaxurl);
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    console.log('💾 Note save response:', response);
                    console.log('💾 Response type:', typeof response);
                    if (response.success) {
                        self.showSuccess((convertyBotConversations.strings && convertyBotConversations.strings.note_saved) || 'Note saved successfully');
                        self.hideAddNoteForm();
                        
                        // Force reload conversation data
                        console.log('🔄 Reloading conversation after note save...');
                        setTimeout(function() {
                            self.viewConversation(self.config.currentConversationId);
                        }, 500);
                    } else {
                        self.showError((response && response.data && response.data.error) || (convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Save note failed');
                    }
                })
                .fail(function() {
                    self.showError((convertyBotConversations.strings && convertyBotConversations.strings.error) || 'Save note failed');
                })
                .always(function() {
                    $('#saveNote').prop('disabled', false).text('Save Note');
                });
        },
        
        // Save admin tag
        saveAdminTag: function() {
            var self = this;
            var tagsInput = $('#tagInput').val().trim();
            
            if (!tagsInput) {
                alert('Please enter at least one tag.');
                return;
            }
            
            // Parse tags from comma-separated string
            var tags = tagsInput.split(',').map(function(tag) {
                return tag.trim();
            }).filter(function(tag) {
                return tag.length > 0;
            });
            
            if (tags.length === 0) {
                alert('Please enter at least one valid tag.');
                return;
            }
            
            var data = {
                action: 'convertybot_save_tags',
                nonce: convertyBotConversations.nonce,
                conversation_id: this.config.currentConversationId,
                tags: tags.join(',')
            };
            
            $('#saveTag').prop('disabled', true).text('Saving...');
            
            $.post(convertyBotConversations.ajaxurl, data)
                .done(function(response) {
                    console.log('🏷️ Tag save response:', response);
                    if (response.success) {
                        self.showSuccess('Tags saved successfully');
                        self.hideAddTagForm();
                        
                        // Force reload conversation data
                        console.log('🔄 Reloading conversation after tag save...');
                        setTimeout(function() {
                            self.viewConversation(self.config.currentConversationId);
                        }, 500);
                    } else {
                        self.showError((response && response.data && response.data.error) || 'Save tags failed');
                    }
                })
                .fail(function() {
                    self.showError('Save tags failed');
                })
                .always(function() {
                    $('#saveTag').prop('disabled', false).text('Save Tags');
                });
        },
        
        // Initialize real-time updates
        initRealTime: function() {
            // WebSocket connection for real-time updates
            // Implementation would depend on your backend WebSocket setup
            this.updateRealTimeStatus('connecting');
            
            // Simulated connection - replace with actual WebSocket implementation
            setTimeout(() => {
                this.updateRealTimeStatus('connected');
            }, 2000);
        },
        
        // Update real-time status
        updateRealTimeStatus: function(status) {
            var indicator = $('#realtimeStatus');
            var icon = indicator.find('.dashicons');
            var text = indicator.find('span:not(.dashicons)');
            
            switch (status) {
                case 'connecting':
                    icon.removeClass().addClass('dashicons dashicons-clock');
                    text.text('Connecting...');
                    indicator.removeClass('connected disconnected').addClass('connecting');
                    break;
                case 'connected':
                    icon.removeClass().addClass('dashicons dashicons-yes-alt');
                    text.text((convertyBotConversations.strings && convertyBotConversations.strings.realtime_connected) || 'Connected');
                    indicator.removeClass('connecting disconnected').addClass('connected');
                    break;
                case 'disconnected':
                    icon.removeClass().addClass('dashicons dashicons-warning');
                    text.text((convertyBotConversations.strings && convertyBotConversations.strings.realtime_disconnected) || 'Disconnected');
                    indicator.removeClass('connecting connected').addClass('disconnected');
                    break;
            }
        },
        
        // Setup auto-refresh
        setupAutoRefresh: function() {
            var self = this;
            
            // Refresh every 30 seconds if not in conversation view
            this.autoRefreshInterval = setInterval(function() {
                if (!self.config.currentConversationId) {
                    self.loadConversations();
                }
            }, 30000);
        },
        
        // Utility functions
        setDateFilter: function(period) {
            var now = new Date();
            var from = new Date();
            
            switch (period) {
                case 'today':
                    from.setHours(0, 0, 0, 0);
                    break;
                case 'yesterday':
                    from.setDate(from.getDate() - 1);
                    from.setHours(0, 0, 0, 0);
                    now.setDate(now.getDate() - 1);
                    now.setHours(23, 59, 59, 999);
                    break;
                case 'week':
                    from.setDate(from.getDate() - 7);
                    break;
                case 'month':
                    from.setMonth(from.getMonth() - 1);
                    break;
            }
            
            this.config.filters.dateFrom = from.toISOString().split('T')[0];
            this.config.filters.dateTo = now.toISOString().split('T')[0];
            this.config.currentPage = 1;
            this.loadConversations();
        },
        
        clearAllFilters: function() {
            $('#conversationSearch').val('');
            $('#statusFilter').val('');
            $('#dateFilter').val('');
            $('#sortFilter').val('date_desc');
            $('#customDateRange').hide();
            
            this.config.filters = {
                search: '',
                status: '',
                dateFrom: '',
                dateTo: '',
                sort: 'date_desc'
            };
            this.config.currentPage = 1;
            this.loadConversations();
        },
        
        // Decode HTML entities
        decodeHtmlEntities: function(str) {
            if (!str) return '';
            
            var element = document.createElement('div');
            if (str && typeof str === 'string') {
                // First decode common HTML entities
                str = str.replace(/&quot;/g, '"')
                        .replace(/&#39;/g, "'")
                        .replace(/&amp;/g, '&')
                        .replace(/&lt;/g, '<')
                        .replace(/&gt;/g, '>')
                        .replace(/<br\s*\/?>/gi, '\n')
                        .replace(/<\/p>/gi, '\n')
                        .replace(/<p>/gi, '')
                        .replace(/<[^>]*>/g, ''); // Remove remaining HTML tags
                
                // Use browser's built-in HTML entity decoder for any remaining entities
                element.innerHTML = str;
                return element.textContent || element.innerText || '';
            }
            return str;
        },
        
        // Format user identifier for display
        formatUserIdentifier: function(email) {
            if (!email) {
                return 'Visiteur Anonyme';
            }
            
            // Handle session-based identifiers
            if (email.startsWith('session_sess_')) {
                var sessionId = email.replace('session_sess_', '');
                var shortId = sessionId.substring(0, 8);
                return 'Session #' + shortId;
            }
            
            // Handle anonymous users
            if (email === 'anonymous') {
                return 'Visiteur Anonyme';
            }
            
            // Handle real email addresses
            if (email.includes('@') && email.includes('.')) {
                return email;
            }
            
            // Fallback for other identifiers
            return 'Utilisateur #' + email.substring(0, 8);
        },
        
        getUserAvatar: function(email) {
            if (email) {
                var hash = this.md5(email.toLowerCase());
                return 'https://www.gravatar.com/avatar/' + hash + '?s=32&d=identicon';
            }
            return 'data:image/svg+xml;base64,PHN2ZyB3aWR0aD0iMzIiIGhlaWdodD0iMzIiIHZpZXdCb3g9IjAgMCAzMiAzMiIgZmlsbD0ibm9uZSIgeG1sbnM9Imh0dHA6Ly93d3cudzMub3JnLzIwMDAvc3ZnIj4KPGNpcmNsZSBjeD0iMTYiIGN5PSIxNiIgcj0iMTYiIGZpbGw9IiNGM0Y0RjYiLz4KPGNpcmNsZSBjeD0iMTYiIGN5PSIxMiIgcj0iNiIgZmlsbD0iIzk3QTNBNCIvPgo8cGF0aCBkPSJNNCAyNkM0IDIwLjQ3NzIgOC40NzcyIDE2IDE0IDE2SDE4QzIzLjUyMjggMTYgMjggMjAuNDc3MiAyOCAyNlYzMkg0VjI2WiIgZmlsbD0iIzk3QTNBNCIvPgo8L3N2Zz4K';
        },
        
        getStatusLabel: function(status) {
            // Ensure status is a string
            if (typeof status !== 'string') {
                console.warn('getStatusLabel received non-string status:', status);
                status = 'active';
            }

            // Get strings from the merged config (this) or fall back to window config
            var strings = this.strings || window.convertyBotConversationsConfig?.strings || {};

            var labels = {
                'active': strings.status_active || 'Active',
                'ended': strings.status_ended || 'Ended',
                'abandoned': strings.status_abandoned || 'Abandoned',
                'transferred': strings.status_transferred || 'Transferred'
            };

            var result = labels[status] || status.charAt(0).toUpperCase() + status.slice(1);
            console.log('getStatusLabel:', status, '->', result);
            return result;
        },
        
        truncateText: function(text, maxLength) {
            if (text.length <= maxLength) return text;
            return text.substr(0, maxLength) + '...';
        },

        // Convert conversations data to CSV format
        convertToCSV: function(conversations) {
            if (!conversations || conversations.length === 0) {
                return '';
            }

            // Define columns
            var headers = ['Session ID', 'User ID', 'Started At', 'Ended At', 'Message Count', 'Status'];
            var rows = [headers.join(',')];

            conversations.forEach(function(conv) {
                var row = [
                    '"' + (conv.sessionId || conv.id || '') + '"',
                    '"' + (conv.userId || conv.userEmail || '') + '"',
                    '"' + (conv.startedAt || conv.createdAt || '') + '"',
                    '"' + (conv.endedAt || '') + '"',
                    conv.messageCount || 0,
                    '"' + (conv.status || 'unknown') + '"'
                ];
                rows.push(row.join(','));
            });

            return rows.join('\n');
        },

        formatTimeAgo: function(timestamp) {
            console.log('formatTimeAgo input:', timestamp, 'type:', typeof timestamp);
            if (!timestamp) {
                console.warn('formatTimeAgo: timestamp is falsy, returning Just now');
                return 'Just now';
            }
            
            if (typeof timestamp === 'object' && timestamp !== null) {
                var extractedTimestamp = null;
                if (timestamp.timestamp) extractedTimestamp = timestamp.timestamp;
                else if (timestamp.$date) extractedTimestamp = timestamp.$date;
                else if (timestamp.updatedAt) extractedTimestamp = timestamp.updatedAt;
                else if (timestamp.createdAt) extractedTimestamp = timestamp.createdAt;
                else if (timestamp.lastActivity) extractedTimestamp = timestamp.lastActivity;
                else if (timestamp.startedAt) extractedTimestamp = timestamp.startedAt;
                else if (timestamp.date) extractedTimestamp = timestamp.date;
                else if (timestamp.time) extractedTimestamp = timestamp.time;
                else if (timestamp.value) extractedTimestamp = timestamp.value;
                else if (timestamp.iso) extractedTimestamp = timestamp.iso;
                else if (timestamp.isoString) extractedTimestamp = timestamp.isoString;
                
                if (extractedTimestamp) {
                    timestamp = extractedTimestamp;
                } else {
                    try {
                        var stringified = JSON.stringify(timestamp);
                        var mongoMatch = stringified.match(/"\$date":"([^"]+)"/);
                        if (mongoMatch) {
                            timestamp = mongoMatch[1];
                        } else {
                            var timestampMatch = stringified.match(/"timestamp":"([^"]+)"/);
                            if (timestampMatch) {
                                timestamp = timestampMatch[1];
                            } else {
                                var dateMatch = stringified.match(/"date":"([^"]+)"/);
                                if (dateMatch) {
                                    timestamp = dateMatch[1];
                                } else {
                                    return 'Just now';
                                }
                            }
                        }
                    } catch (e) {
                        return 'Just now';
                    }
                }
            }
            
            if (typeof timestamp !== 'string' && typeof timestamp !== 'number') {
                timestamp = String(timestamp);
            }
            
            try {
                var now = new Date();
                var date = new Date(timestamp);
                if (isNaN(date.getTime())) {
                    return 'Just now';
                }
                
                var diff = now - date;
                if (diff < 0) {
                    return 'Just now';
                }
                
                var seconds = Math.floor(diff / 1000);
                var minutes = Math.floor(seconds / 60);
                var hours = Math.floor(minutes / 60);
                var days = Math.floor(hours / 24);
                var months = Math.floor(days / 30);
                var years = Math.floor(months / 12);
                
                if (years > 0) {
                    return years === 1 ? '1 year ago' : years + ' years ago';
                } else if (months > 0) {
                    return months === 1 ? '1 month ago' : months + ' months ago';
                } else if (days > 0) {
                    return days === 1 ? 'Yesterday' : days + ' days ago';
                } else if (hours > 0) {
                    return hours === 1 ? '1 hour ago' : hours + ' hours ago';
                } else if (minutes > 0) {
                    return minutes === 1 ? '1 minute ago' : minutes + ' minutes ago';
                } else if (seconds > 30) {
                    return seconds + ' seconds ago';
                } else {
                    return 'Just now';
                }
                
            } catch (error) {
                return 'Just now';
            }
        },
        
        formatDuration: function(seconds) {
            if (seconds === null || seconds === undefined || seconds === '' || seconds === 0) {
                return '0s';
            }
            
            if (typeof seconds === 'object' && seconds !== null) {
                var extractedValue = null;
                if (seconds.duration !== undefined && seconds.duration !== null) extractedValue = seconds.duration;
                else if (seconds.seconds !== undefined && seconds.seconds !== null) extractedValue = seconds.seconds;
                else if (seconds.value !== undefined && seconds.value !== null) extractedValue = seconds.value;
                else if (seconds.totalSeconds !== undefined && seconds.totalSeconds !== null) extractedValue = seconds.totalSeconds;
                else if (seconds.timeSpent !== undefined && seconds.timeSpent !== null) extractedValue = seconds.timeSpent;
                else if (seconds.milliseconds !== undefined && seconds.milliseconds !== null) extractedValue = seconds.milliseconds / 1000;
                else if (seconds.ms !== undefined && seconds.ms !== null) extractedValue = seconds.ms / 1000;
                else if (seconds.total !== undefined && seconds.total !== null) extractedValue = seconds.total;
                else if (seconds.time !== undefined && seconds.time !== null) extractedValue = seconds.time;
                else if (seconds.length !== undefined && seconds.length !== null) extractedValue = seconds.length;
                
                if (extractedValue !== null) {
                    seconds = extractedValue;
                } else {
                    try {
                        var stringified = JSON.stringify(seconds);
                        var durationMatch = stringified.match(/"duration":(\d+(?:\.\d+)?)/);
                        if (durationMatch) {
                            seconds = parseFloat(durationMatch[1]);
                        } else {
                            var secondsMatch = stringified.match(/"seconds":(\d+(?:\.\d+)?)/);
                            if (secondsMatch) {
                                seconds = parseFloat(secondsMatch[1]);
                            } else {
                                var numMatch = stringified.match(/(\d+(?:\.\d+)?)/);
                                if (numMatch) {
                                    seconds = parseFloat(numMatch[1]);
                                } else {
                                    return '0s';
                                }
                            }
                        }
                    } catch (e) {
                        return '0s';
                    }
                }
            }
            
            var numSeconds = parseFloat(seconds);
            if (isNaN(numSeconds)) {
                return '0s';
            }
            
            numSeconds = Math.abs(numSeconds);
            
            var hours = Math.floor(numSeconds / 3600);
            var minutes = Math.floor((numSeconds % 3600) / 60);
            var secs = Math.floor(numSeconds % 60);
            
            if (hours > 0) {
                return hours + 'h ' + minutes + 'm';
            } else if (minutes > 0) {
                return minutes + 'm ' + secs + 's';
            } else {
                return secs + 's';
            }
        },
        
        formatMessageContent: function(content) {
            if (!content) return '';
            
            // Ensure content is a string
            content = String(content);
            
            // First handle any existing HTML breaks that might be encoded
            content = content
                .replace(/&lt;br\s*\/?&gt;/gi, '<br>')
                .replace(/&lt;\/p&gt;/gi, '</p>')
                .replace(/&lt;p&gt;/gi, '<p>');
            
            // Decode HTML entities that may have been double-encoded
            var decoded = this.decodeHtmlEntities(content);
            
            // Convert newlines to <br> tags and detect links
            return decoded
                .replace(/\r?\n/g, '<br>')
                .replace(/\r/g, '<br>')
                .replace(/(https?:\/\/[^\s<>]+)/g, '<a href="$1" target="_blank" rel="noopener noreferrer">$1</a>');
        },
        
        updatePagination: function(pagination) {
            if (!pagination) {
                console.log('⚠️ updatePagination: no pagination data');
                return;
            }

            console.log('📄 updatePagination called with:', pagination);

            this.config.totalConversations = pagination.total;
            this.config.totalPages = pagination.totalPages;
            // CRITICAL: Sync currentPage from server response
            if (pagination.currentPage) {
                this.config.currentPage = pagination.currentPage;
            }

            console.log('📄 Updated config:', {
                currentPage: this.config.currentPage,
                totalPages: this.config.totalPages,
                totalConversations: this.config.totalConversations
            });

            var paginationHtml = '';

            if (pagination.totalPages > 1) {
                // Previous button
                if (pagination.currentPage > 1) {
                    paginationHtml += '<a class="pagination-link" data-page="' + (pagination.currentPage - 1) + '">&laquo; Previous</a>';
                }
                
                // Page numbers
                var startPage = Math.max(1, pagination.currentPage - 2);
                var endPage = Math.min(pagination.totalPages, pagination.currentPage + 2);
                
                if (startPage > 1) {
                    paginationHtml += '<a class="pagination-link" data-page="1">1</a>';
                    if (startPage > 2) {
                        paginationHtml += '<span class="pagination-dots">...</span>';
                    }
                }
                
                for (var i = startPage; i <= endPage; i++) {
                    if (i === pagination.currentPage) {
                        paginationHtml += '<span class="pagination-current">' + i + '</span>';
                    } else {
                        paginationHtml += '<a class="pagination-link" data-page="' + i + '">' + i + '</a>';
                    }
                }
                
                if (endPage < pagination.totalPages) {
                    if (endPage < pagination.totalPages - 1) {
                        paginationHtml += '<span class="pagination-dots">...</span>';
                    }
                    paginationHtml += '<a class="pagination-link" data-page="' + pagination.totalPages + '">' + pagination.totalPages + '</a>';
                }
                
                // Next button
                if (pagination.currentPage < pagination.totalPages) {
                    paginationHtml += '<a class="pagination-link" data-page="' + (pagination.currentPage + 1) + '">Next &raquo;</a>';
                }
            }
            
            $('#paginationControls').html(paginationHtml);
            
            // Update pagination info
            var start = (pagination.currentPage - 1) * this.config.perPage + 1;
            var end = Math.min(pagination.currentPage * this.config.perPage, pagination.total);
            $('#paginationInfo').text('Showing ' + start + '-' + end + ' of ' + pagination.total + ' conversations');
        },
        
        updateConversationCount: function(count) {
            $('#conversationsCount').text('(' + count + ')');
        },
        
        // Generate conversation HTML when templates fail
        generateConversationHTML: function(data) {
            var html = '<div class="conversation-item" data-conversation-id="' + data.id + '">';
            html += '<div class="conversation-checkbox">';
            html += '<input type="checkbox" class="conversation-select" value="' + data.id + '" />';
            html += '</div>';
            html += '<div class="conversation-content">';
            html += '<div class="conversation-main">';
            html += '<div class="user-info">';
            html += '<div class="user-avatar"><img src="' + data.userAvatar + '" alt="User" /></div>';
            html += '<div class="user-details">';
            // ✅ FIX: Show name + email + ID for complete user info
            if (data.userName) {
                // Have name - show it prominently
                html += '<strong class="user-name">' + data.userName + '</strong>';
                if (data.userEmail) {
                    html += '<span class="user-email-secondary">' + data.userEmail + '</span>';
                }
            } else if (data.userEmail) {
                // No name but have email
                html += '<strong class="user-email">' + data.userEmail + '</strong>';
            } else {
                // Fallback to displayName
                html += '<strong class="user-email">' + (data.userDisplayName || 'Anonymous') + '</strong>';
            }
            // ✅ NEW: Always show WordPress User ID if available
            if (data.userId && data.userId.startsWith('user_')) {
                var wpUserId = data.userId.replace('user_', '');
                html += '<span class="user-wp-id">ID: ' + wpUserId + '</span>';
            }
            if (data.userIP) html += '<span class="user-ip">' + data.userIP + '</span>';
            html += '</div>';
            html += '</div>';
            html += '<div class="conversation-preview">';
            html += '<div class="last-message">' + data.lastMessage + '</div>';
            html += '<div class="message-count">' + data.messageCount + ' messages</div>';
            html += '</div>';
            html += '</div>';
            html += '<div class="conversation-meta">';
            html += '<div class="status-badge status-' + data.status + '">' + data.statusText + '</div>';
            html += '<div class="conversation-time">' + data.timeAgoText + '</div>';
            html += '<div class="conversation-duration">' + data.duration + '</div>';
            if (data.productsCount > 0) html += '<div class="products-discussed">' + data.productsCount + ' products</div>';
            if (data.couponsCount > 0) html += '<div class="coupons-generated">' + data.couponsCount + ' coupons</div>';
            // FIXED: Properly format tags for display
            if (data.tags && Array.isArray(data.tags) && data.tags.length > 0) {
                html += '<div class="conversation-tags">' + this.formatTagsForDisplay(data.tags) + '</div>';
            }
            html += '</div>';
            html += '</div>';
            html += '<div class="conversation-actions">';
            html += '<button type="button" class="button-link view-conversation" data-conversation-id="' + data.id + '">View</button>';
            html += '</div>';
            html += '</div>';
            return html;
        },
        
        // Generate message HTML when templates fail
        generateMessageHTML: function(data) {
            var html = '<div class="message-item ' + data.messageType + '" data-message-id="' + data.id + '">';
            html += '<div class="message-avatar"><img src="' + data.avatar + '" alt="' + data.author + '" /></div>';
            html += '<div class="message-content">';
            html += '<div class="message-header">';
            html += '<span class="message-author">' + data.author + '</span>';
            html += '<span class="message-time">' + data.timestamp + '</span>';
            if (data.readReceipt) html += '<span class="read-receipt">✓✓</span>';
            html += '</div>';
            html += '<div class="message-body">' + data.content + '</div>';
            if (data.reactions && data.reactions.length > 0) {
                html += '<div class="message-reactions">';
                data.reactions.forEach(function(reaction) {
                    html += '<span class="reaction" data-emoji="' + reaction.emoji + '" data-count="' + reaction.count + '">';
                    html += reaction.emoji + ' ' + reaction.count;
                    html += '</span>';
                });
                html += '</div>';
            }
            if (data.products && data.products.length > 0) {
                html += '<div class="message-products">';
                html += '<h5>Products Mentioned</h5>';
                data.products.forEach(function(product) {
                    html += '<div class="product-mention">';
                    html += '<img src="' + product.image + '" alt="' + product.name + '" />';
                    html += '<span>' + product.name + ' - ' + product.price + '</span>';
                    html += '</div>';
                });
                html += '</div>';
            }
            html += '</div>';
            html += '</div>';
            return html;
        },
        
        showSuccess: function(message) {
            this.showNotice(message, 'success');
        },
        
        showError: function(message) {
            // Check if it's a 403 error (subscription expired)
            if (message && (message.indexOf('403') !== -1 || message.indexOf('Forbidden') !== -1)) {
                this.showSubscriptionExpiredNotice();
            } else {
                this.showNotice(message, 'error');
            }
        },

        showSubscriptionExpiredNotice: function() {
            var subscriptionUrl = convertyBotConversations.adminUrl + 'admin.php?page=convertybot-subscription';
            var noticeHtml = '<div class="notice notice-error" style="border-left: 4px solid #d63638; padding: 15px;">' +
                '<div style="display: flex; align-items: center; gap: 15px;">' +
                    '<span class="dashicons dashicons-lock" style="font-size: 32px; color: #d63638;"></span>' +
                    '<div style="flex: 1;">' +
                        '<h3 style="margin: 0 0 8px 0; font-size: 16px; color: #d63638;">🔒 Conversations Unavailable - Subscription Expired</h3>' +
                        '<p style="margin: 0 0 10px 0; font-size: 14px; color: #50575e;">Your subscription has expired. Upgrade now to access conversation history and all premium features.</p>' +
                        '<a href="' + subscriptionUrl + '" class="button button-primary" style="background: #d63638; border-color: #d63638; text-decoration: none;">View Plans & Upgrade</a>' +
                    '</div>' +
                '</div>' +
            '</div>';
            var notice = $(noticeHtml);
            $('.wrap h1').after(notice);
        },

        showNotice: function(message, type) {
            var notice = $('<div class="notice notice-' + type + ' is-dismissible"><p>' + message + '</p></div>');
            $('.wrap h1').after(notice);

            setTimeout(function() {
                notice.fadeOut(function() {
                    notice.remove();
                });
            }, 5000);
        },

        // Format tags for display in conversation list
        formatTagsForDisplay: function(tags) {
            if (!tags || tags.length === 0) {
                return '';
            }
            return tags.map(tag => '<span class="tag">' + tag + '</span>').join('');
        },

        // Format date and time for display
        formatDateTime: function(timestamp) {
            if (!timestamp) return 'Unknown';
            
            // Handle object types
            if (typeof timestamp === 'object' && timestamp !== null) {
                if (timestamp.$date) timestamp = timestamp.$date;
                else if (timestamp.timestamp) timestamp = timestamp.timestamp;
                else if (timestamp.createdAt) timestamp = timestamp.createdAt;
                else if (timestamp.updatedAt) timestamp = timestamp.updatedAt;
                else return 'Unknown';
            }
            
            try {
                var date = new Date(timestamp);
                if (isNaN(date.getTime())) return 'Unknown';
                return date.toLocaleDateString() + ' at ' + date.toLocaleTimeString();
            } catch (error) {
                return 'Unknown';
            }
        },

        // Format author name for display
        formatAuthorName: function(authorId) {
            if (!authorId) return 'Admin';
            
            // If it's already a readable name (not an ObjectId), return it
            if (typeof authorId === 'string' && !authorId.match(/^[a-f0-9]{24}$/)) {
                return authorId;
            }
            
            // If it's an ObjectId (24 character hex string), show a formatted version
            if (typeof authorId === 'string' && authorId.match(/^[a-f0-9]{24}$/)) {
                return 'Admin ' + authorId.substring(0, 6).toUpperCase();
            }
            
            // If it's an object with name property
            if (typeof authorId === 'object' && authorId.name) {
                return authorId.name;
            }
            
            // Default fallback
            return 'Admin';
        }
    };
    
})(jQuery);