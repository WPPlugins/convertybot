/**
 * ConvertyBot Migration Handler
 * Forces guest-to-user migration when a visitor creates an account
 * This script runs independently of the chatbot
 */
(function($) {
    'use strict';

    var MigrationHandler = {
        debug: true,

        log: function(message, data) {
            if (this.debug) {
                if (data) {
                    console.log('[ConvertyBot Migration] ' + message, data);
                } else {
                    console.log('[ConvertyBot Migration] ' + message);
                }
            }
        },

        error: function(message, data) {
            console.error('[ConvertyBot Migration ERROR] ' + message, data || '');
        },

        init: function() {
            this.log('========================================');
            this.log('Migration Handler Initialized');
            this.log('========================================');

            // Check if config is available
            if (typeof convertyBotConfig === 'undefined') {
                this.log('Config not available, waiting...');
                return;
            }

            this.log('User logged in: ' + convertyBotConfig.isLoggedIn);
            this.log('User ID: ' + convertyBotConfig.userId);
            this.log('User Email: ' + convertyBotConfig.userEmail);
            this.log('User Name: ' + convertyBotConfig.userName);

            // Only proceed if user is logged in
            if (!convertyBotConfig.isLoggedIn || !convertyBotConfig.userId) {
                this.log('User not logged in, migration not needed');
                return;
            }

            // Get guest ID from multiple sources
            var guestId = this.getGuestId();
            this.log('Guest ID found: ' + guestId);

            if (!guestId) {
                this.log('No guest ID found, nothing to migrate');
                return;
            }

            // Check if we need to migrate
            var migrationKey = 'cb_migrated_' + convertyBotConfig.userId + '_' + guestId;
            var alreadyMigrated = localStorage.getItem(migrationKey);

            this.log('Migration key: ' + migrationKey);
            this.log('Already migrated: ' + alreadyMigrated);

            if (alreadyMigrated === 'success') {
                this.log('Migration already completed successfully');
                return;
            }

            // Force migration
            this.log('🔄 Starting forced migration...');
            this.triggerMigration(guestId, migrationKey);
        },

        getGuestId: function() {
            // Try localStorage first (most reliable)
            var guestId = localStorage.getItem('convertybot_guest_id');
            if (guestId) {
                this.log('Found guestId in localStorage: ' + guestId);
                return guestId;
            }

            // Try cookie
            guestId = this.getCookie('convertybot_guest_id');
            if (guestId) {
                this.log('Found guestId in cookie: ' + guestId);
                return guestId;
            }

            // Try sessionStorage
            guestId = sessionStorage.getItem('convertybot_guest_id');
            if (guestId) {
                this.log('Found guestId in sessionStorage: ' + guestId);
                return guestId;
            }

            return null;
        },

        getCookie: function(name) {
            var match = document.cookie.match(new RegExp('(^| )' + name + '=([^;]+)'));
            return match ? match[2] : null;
        },

        triggerMigration: function(guestId, migrationKey) {
            var self = this;

            var migrationData = {
                guestId: guestId,
                userId: convertyBotConfig.userId,
                userEmail: convertyBotConfig.userEmail || '',
                userName: convertyBotConfig.userName || '',
                fingerprint: localStorage.getItem('convertybot_fingerprint') || ''
            };

            this.log('Migration data:', migrationData);

            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_migrate_guest_data',
                    nonce: convertyBotConfig.nonce,
                    migrationData: JSON.stringify(migrationData)
                },
                success: function(response) {
                    self.log('Migration response:', response);

                    if (response.success) {
                        self.log('✅ Migration successful!', response.data);
                        // Mark as migrated
                        localStorage.setItem(migrationKey, 'success');

                        // Also call the backend API directly for extra safety
                        self.triggerBackendMigration(guestId, migrationData);
                    } else {
                        self.error('Migration failed:', response.data);
                        localStorage.setItem(migrationKey, 'failed');
                    }
                },
                error: function(xhr, status, error) {
                    self.error('Migration AJAX error:', {
                        status: status,
                        error: error,
                        response: xhr.responseText
                    });
                    localStorage.setItem(migrationKey, 'error');
                }
            });
        },

        triggerBackendMigration: function(guestId, migrationData) {
            var self = this;

            // Also call the backend API directly
            if (!convertyBotConfig.apiUrl) {
                this.log('No API URL configured, skipping direct backend call');
                return;
            }

            var apiKey = this.getApiKey();
            if (!apiKey) {
                this.log('No API key available, skipping direct backend call');
                return;
            }

            this.log('Calling backend API directly...');

            $.ajax({
                url: convertyBotConfig.apiUrl + '/user-profile/migrate-guest',
                type: 'POST',
                contentType: 'application/json',
                headers: {
                    'X-API-Key': apiKey
                },
                data: JSON.stringify({
                    guestId: guestId,
                    newUserIdentifier: 'user_' + convertyBotConfig.userId,
                    wpProfileData: {
                        user_id: convertyBotConfig.userId,
                        user_email: migrationData.userEmail,
                        display_name: migrationData.userName,
                        first_name: '',
                        last_name: ''
                    }
                }),
                success: function(response) {
                    self.log('Backend API migration response:', response);
                },
                error: function(xhr, status, error) {
                    self.log('Backend API error (non-critical):', error);
                }
            });
        },

        getApiKey: function() {
            // Try to get API key from various sources
            if (typeof convertyBotConfig !== 'undefined' && convertyBotConfig.apiKey) {
                return convertyBotConfig.apiKey;
            }
            return null;
        }
    };

    // Initialize when DOM is ready
    $(document).ready(function() {
        // Small delay to ensure convertyBotConfig is loaded
        setTimeout(function() {
            MigrationHandler.init();
        }, 500);
    });

    // Also try on window load as backup
    $(window).on('load', function() {
        setTimeout(function() {
            if (typeof convertyBotConfig !== 'undefined' && convertyBotConfig.isLoggedIn) {
                MigrationHandler.init();
            }
        }, 1000);
    });

})(jQuery);
