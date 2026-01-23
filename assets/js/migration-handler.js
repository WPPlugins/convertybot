/**
 * ConvertyBot Migration Handler
 * Forces guest-to-user migration when a visitor creates an account
 * This script runs independently of the chatbot
 */
(function($) {
    'use strict';

    var MigrationHandler = {
        init: function() {
            // Check if config is available
            if (typeof convertyBotConfig === 'undefined') {
                return;
            }

            // Only proceed if user is logged in
            if (!convertyBotConfig.isLoggedIn || !convertyBotConfig.userId) {
                return;
            }

            // Get guest ID from multiple sources
            var guestId = this.getGuestId();

            if (!guestId) {
                return;
            }

            // Check if we need to migrate
            var migrationKey = 'cb_migrated_' + convertyBotConfig.userId + '_' + guestId;
            var alreadyMigrated = localStorage.getItem(migrationKey);

            if (alreadyMigrated === 'success') {
                return;
            }

            // Force migration
            this.triggerMigration(guestId, migrationKey);
        },

        getGuestId: function() {
            // Try localStorage first (most reliable)
            var guestId = localStorage.getItem('convertybot_guest_id');
            if (guestId) {
                return guestId;
            }

            // Try cookie
            guestId = this.getCookie('convertybot_guest_id');
            if (guestId) {
                return guestId;
            }

            // Try sessionStorage
            guestId = sessionStorage.getItem('convertybot_guest_id');
            if (guestId) {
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

            $.ajax({
                url: convertyBotConfig.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'convertybot_migrate_guest_data',
                    nonce: convertyBotConfig.nonce,
                    migrationData: JSON.stringify(migrationData)
                },
                success: function(response) {
                    if (response.success) {
                        // Mark as migrated
                        localStorage.setItem(migrationKey, 'success');

                        // Also call the backend API directly for extra safety
                        self.triggerBackendMigration(guestId, migrationData);
                    } else {
                        localStorage.setItem(migrationKey, 'failed');
                    }
                },
                error: function(xhr, status, error) {
                    localStorage.setItem(migrationKey, 'error');
                }
            });
        },

        triggerBackendMigration: function(guestId, migrationData) {
            // Also call the backend API directly
            if (!convertyBotConfig.apiUrl) {
                return;
            }

            var apiKey = this.getApiKey();
            if (!apiKey) {
                return;
            }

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
                })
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
