/**
 * Visitor Journeys Admin Page JavaScript
 * Handles all interactions, API calls, and rendering for visitor journey tracking
 */

(function($) {
    'use strict';

    // Configuration
    const config = window.convertyBotVisitorJourneys || window.ConvertyBotJourneysConfig || {};
    const API_URL = config.apiUrl || '';
    const API_KEY = config.apiKey || '';
    const SHOP_DOMAIN = config.shopDomain || '';
    const NONCE = config.nonce || '';

    // Configuration validation
    const MAX_RETRIES = 3;
    const RETRY_DELAY = 1000; // ms
    const REQUEST_TIMEOUT = 30000; // 30 seconds

    // State management
    let currentFilters = {
        dateRange: '7',
        startDate: null,
        endDate: null,
        status: '',
        engagement: '',
        page: 1,
        limit: 20
    };

    let currentSession = null;
    let sessionsData = null;

    // Active AJAX requests for cancellation
    let activeRequests = {
        overview: null,
        sessions: null,
        journey: null
    };

    /**
     * Initialize the page
     */
    function init() {
        console.log('Initializing Visitor Journeys Dashboard');
        console.log('Using WordPress AJAX URL:', typeof ajaxurl !== 'undefined' ? ajaxurl : 'Not defined');

        // Validate configuration
        if (!validateConfiguration()) {
            showError('Configuration error: WordPress AJAX not available.');
            return;
        }

        // Bind event listeners
        bindEventListeners();

        // Load initial data
        loadOverviewStats();
        loadSessions();
    }

    /**
     * Validate required configuration
     */
    function validateConfiguration() {
        if (typeof ajaxurl === 'undefined' || !ajaxurl || ajaxurl.trim() === '') {
            console.error('WordPress AJAX URL is missing');
            return false;
        }
        return true;
    }

    /**
     * Bind all event listeners
     */
    function bindEventListeners() {
        // Date range change
        $('#date-range-select').on('change', function() {
            const value = $(this).val();
            if (value === 'custom') {
                $('.custom-date-inputs').slideDown();
            } else {
                $('.custom-date-inputs').slideUp();
                currentFilters.dateRange = value;
            }
        });

        // Apply filters
        $('#apply-filters-btn').on('click', applyFilters);

        // Reset filters
        $('#reset-filters-btn').on('click', resetFilters);

        // Refresh data
        $('#refresh-data-btn').on('click', function() {
            loadOverviewStats();
            loadSessions();
        });

        // Search sessions
        let searchTimeout;
        $('#search-sessions').on('keyup', function() {
            clearTimeout(searchTimeout);
            searchTimeout = setTimeout(function() {
                // Implement search filtering (client-side for now)
                filterSessionsTable($('#search-sessions').val());
            }, 300);
        });

        // Export sessions
        $('#export-sessions-btn').on('click', exportSessions);

        // View journey button (delegated)
        $(document).on('click', '.view-journey-btn', function() {
            const sessionId = $(this).data('session-id');
            viewJourneyDetails(sessionId);
        });

        // Back to list
        $('#back-to-list-btn').on('click', function() {
            showSessionsList();
        });

        // Pagination (delegated)
        $(document).on('click', '.pagination-link', function(e) {
            e.preventDefault();
            const page = $(this).data('page');
            console.log('[Pagination] Clicked page:', page, 'Current page:', currentFilters.page);
            if (page && page !== currentFilters.page) {
                currentFilters.page = page;
                console.log('[Pagination] Loading page:', currentFilters.page);
                loadSessions();
            } else {
                console.log('[Pagination] Same page, not reloading');
            }
        });
    }

    /**
     * Apply filters and reload data
     */
    function applyFilters() {
        const dateRange = $('#date-range-select').val();

        if (dateRange === 'custom') {
            currentFilters.startDate = $('#start-date').val();
            currentFilters.endDate = $('#end-date').val();

            if (!currentFilters.startDate || !currentFilters.endDate) {
                alert('Please select both start and end dates');
                return;
            }
        } else {
            currentFilters.dateRange = dateRange;
            currentFilters.startDate = null;
            currentFilters.endDate = null;
        }

        currentFilters.status = $('#status-filter').val();
        currentFilters.engagement = $('#engagement-filter').val();
        currentFilters.page = 1; // Reset to first page

        loadOverviewStats();
        loadSessions();
    }

    /**
     * Reset all filters to defaults
     */
    function resetFilters() {
        $('#date-range-select').val('7');
        $('#status-filter').val('');
        $('#engagement-filter').val('');
        $('#search-sessions').val('');
        $('.custom-date-inputs').hide();

        currentFilters = {
            dateRange: '7',
            startDate: null,
            endDate: null,
            status: '',
            engagement: '',
            page: 1,
            limit: 20
        };

        loadOverviewStats();
        loadSessions();
    }

    /**
     * Load overview statistics with retry logic
     */
    function loadOverviewStats(retryCount = 0) {
        // Cancel any existing overview request
        if (activeRequests.overview) {
            activeRequests.overview.abort();
        }

        const params = buildDateParams();

        // Debug: log NONCE value
        console.log('[Overview] NONCE value:', NONCE, 'Config:', config);

        activeRequests.overview = $.ajax({
            url: ajaxurl,
            method: 'GET',
            timeout: REQUEST_TIMEOUT,
            data: {
                action: 'convertybot_get_engagement_overview',
                ...params,
                nonce: NONCE  // Put nonce LAST to prevent override
            },
            success: function(response) {
                activeRequests.overview = null;
                if (response.success && response.data) {
                    updateOverviewStats(response.data.overview);
                    $('#stats-overview').slideDown();
                } else {
                    console.warn('Unexpected response format:', response);
                }
            },
            error: function(xhr, status, error) {
                activeRequests.overview = null;

                // Don't retry if request was aborted
                if (status === 'abort') {
                    console.log('Overview request aborted');
                    return;
                }

                console.error('Error loading overview stats:', error, 'Status:', status);
                console.error('Response:', xhr.responseText);

                // Retry logic for network errors
                if (retryCount < MAX_RETRIES && (status === 'timeout' || status === 'error')) {
                    console.log(`Retrying overview stats (attempt ${retryCount + 1}/${MAX_RETRIES})...`);
                    setTimeout(function() {
                        loadOverviewStats(retryCount + 1);
                    }, RETRY_DELAY * (retryCount + 1));
                } else if (xhr.status === 401) {
                    showError('Authentication failed. Please check your API key.');
                } else if (xhr.status === 403) {
                    showError('Access denied. Please check your permissions.');
                } else {
                    showError('Failed to load overview statistics. Please try refreshing.');
                }
            }
        });
    }

    /**
     * Update overview statistics display
     */
    function updateOverviewStats(stats) {
        $('#stat-total-sessions').text(stats.totalSessions || 0);
        $('#stat-avg-engagement').text((stats.avgEngagementScore || 0) + '%');
        $('#stat-conversion-rate').text((stats.conversionRate || 0) + '%');
        $('#stat-bounce-rate').text((stats.bounceRate || 0) + '%');
    }

    /**
     * Load sessions list with retry logic
     */
    function loadSessions(retryCount = 0) {
        // Cancel any existing sessions request
        if (activeRequests.sessions) {
            activeRequests.sessions.abort();
        }

        showLoading();

        const params = buildDateParams();
        const engagementParams = buildEngagementParams();

        const requestData = {
            action: 'convertybot_get_engagement_sessions',
            status: currentFilters.status || undefined,
            paged: currentFilters.page, // Use 'paged' instead of 'page' to avoid WordPress conflict
            limit: currentFilters.limit,
            ...params,
            ...engagementParams,
            nonce: NONCE  // Put nonce LAST to prevent override
        };

        console.log('[Sessions] Request data:', requestData, 'NONCE:', NONCE);

        activeRequests.sessions = $.ajax({
            url: ajaxurl,
            method: 'GET',
            timeout: REQUEST_TIMEOUT,
            data: requestData,
            success: function(response) {
                activeRequests.sessions = null;
                hideLoading();

                console.log('[Sessions] Response:', response);

                if (response.success && response.data) {
                    sessionsData = response.data;
                    console.log('[Sessions] Pagination received:', response.data.pagination);
                    renderSessionsList(response.data);
                    renderPagination(response.data.pagination);

                    if (response.data.sessions.length === 0) {
                        showEmptyState();
                    } else {
                        hideEmptyState();
                    }
                } else {
                    console.warn('Unexpected response format:', response);
                    showError('Unexpected data format received.');
                }
            },
            error: function(xhr, status, error) {
                activeRequests.sessions = null;

                // Don't retry if request was aborted
                if (status === 'abort') {
                    console.log('Sessions request aborted');
                    hideLoading();
                    return;
                }

                console.error('Error loading sessions:', error, 'Status:', status);
                console.error('Response:', xhr.responseText);
                hideLoading();

                // Retry logic for network errors
                if (retryCount < MAX_RETRIES && (status === 'timeout' || status === 'error')) {
                    console.log(`Retrying sessions (attempt ${retryCount + 1}/${MAX_RETRIES})...`);
                    setTimeout(function() {
                        loadSessions(retryCount + 1);
                    }, RETRY_DELAY * (retryCount + 1));
                } else if (xhr.status === 401) {
                    showError('Authentication failed. Please check your API key.');
                } else if (xhr.status === 403) {
                    showError('Access denied. Please check your permissions.');
                } else if (xhr.status === 404) {
                    showEmptyState();
                } else {
                    showError('Failed to load sessions. Please try refreshing the page.');
                }
            }
        });
    }

    /**
     * Build date parameters based on current filters
     */
    function buildDateParams() {
        const params = {};

        if (currentFilters.startDate && currentFilters.endDate) {
            params.startDate = new Date(currentFilters.startDate).toISOString();
            params.endDate = new Date(currentFilters.endDate).toISOString();
        } else if (currentFilters.dateRange) {
            const days = parseInt(currentFilters.dateRange);
            if (days === 0 || currentFilters.dateRange === 'today') {
                // Today
                const today = new Date();
                today.setHours(0, 0, 0, 0);
                params.startDate = today.toISOString();
                params.endDate = new Date().toISOString();
            } else {
                // Last N days
                const endDate = new Date();
                const startDate = new Date();
                startDate.setDate(startDate.getDate() - days);
                params.startDate = startDate.toISOString();
                params.endDate = endDate.toISOString();
            }
        }

        return params;
    }

    /**
     * Build engagement parameters
     */
    function buildEngagementParams() {
        const params = {};

        if (currentFilters.engagement === 'high') {
            params.minEngagement = 70;
            params.maxEngagement = 100;
        } else if (currentFilters.engagement === 'medium') {
            params.minEngagement = 40;
            params.maxEngagement = 69;
        } else if (currentFilters.engagement === 'low') {
            params.minEngagement = 0;
            params.maxEngagement = 39;
        }

        return params;
    }

    /**
     * Render sessions list
     */
    function renderSessionsList(data) {
        const tbody = $('#sessions-table-body');
        tbody.empty();

        if (!data.sessions || data.sessions.length === 0) {
            return;
        }

        data.sessions.forEach(function(session) {
            // Determine if this is a registered user or guest
            const isRegisteredUser = session.userId && session.userId.startsWith('user_');
            const migratedFromGuest = session.migratedFromGuestId || session.userInfo?.migratedFrom;

            // ✅ FIX: Extract WordPress user ID from user_123 format
            const wpUserId = session.userId && session.userId.startsWith('user_')
                ? session.userId.replace('user_', '')
                : null;

            // ✅ FIX: Get migration date when guest became authenticated client
            const migratedAt = session.migratedAt || session.userInfo?.migratedAt || null;
            const migratedAtFormatted = migratedAt ? formatDateTime(migratedAt) : null;

            const rowData = {
                sessionId: session.sessionId,
                sessionIdShort: session.sessionId.substring(0, 12) + '...',
                guestId: session.guestId || session.userId || 'N/A',
                wpUserId: wpUserId,
                guestIdShort: (session.guestId || session.userId) ? (session.guestId || session.userId).substring(0, 15) + '...' : 'N/A',
                startTimeFormatted: formatDateTime(session.startTime),
                durationFormatted: formatDuration(session.duration),
                engagementScore: Math.round(session.engagementScore || 0),
                pageViews: session.pageViews || 0,
                productsViewed: session.productsViewed || 0,
                status: session.status || 'unknown',
                statusLabel: capitalizeFirst(session.status || 'unknown'),
                // ✅ FIX: User info - show actual name/email, or WordPress User ID as fallback (not just "User")
                isRegisteredUser: isRegisteredUser,
                userName: session.userName || session.userInfo?.userName || null,
                userEmail: session.userEmail || session.userInfo?.userEmail || null,
                migratedFromGuest: migratedFromGuest,
                // ✅ NEW: Migration date when visitor became authenticated client
                migratedAt: migratedAtFormatted
            };

            // Build visitor cell HTML based on user type
            let visitorHtml = '';
            if (rowData.isRegisteredUser) {
                // ✅ FIX: Show actual user details, or WordPress User ID if name not available
                const displayName = rowData.userName || (rowData.wpUserId ? `WordPress User #${rowData.wpUserId}` : 'Registered User');
                const displayEmail = rowData.userEmail || '';

                // ✅ FIX: Build conversion info with date
                let conversionInfo = '';
                if (rowData.migratedFromGuest) {
                    const conversionTitle = rowData.migratedAt
                        ? `Converted on ${rowData.migratedAt} from guest: ${escapeHtml(rowData.migratedFromGuest)}`
                        : `Converted from guest: ${escapeHtml(rowData.migratedFromGuest)}`;

                    conversionInfo = `
                        <div class="conversion-info">
                            <span class="migration-badge" title="${conversionTitle}">
                                <span class="dashicons dashicons-yes-alt"></span> Converted
                            </span>
                            ${rowData.migratedAt ? `<span class="conversion-date" title="Date became client">${rowData.migratedAt}</span>` : ''}
                        </div>
                    `;
                }

                // ✅ FIX: Build comprehensive tooltip with name + email + ID
                let tooltipParts = [escapeHtml(displayName)];
                if (displayEmail) tooltipParts.push(`📧 ${escapeHtml(displayEmail)}`);
                if (rowData.wpUserId) tooltipParts.push(`🆔 WordPress User #${rowData.wpUserId}`);
                const fullTooltip = tooltipParts.join('\n');

                visitorHtml = `
                    <div class="visitor-info visitor-registered">
                        <span class="visitor-type-badge registered" title="Registered User">
                            <span class="dashicons dashicons-admin-users"></span>
                        </span>
                        <div class="visitor-details" title="${fullTooltip}">
                            <span class="visitor-name">${escapeHtml(displayName)}</span>
                            ${displayEmail ? `<span class="visitor-email">${escapeHtml(displayEmail)}</span>` : ''}
                            ${rowData.wpUserId ? `<span class="visitor-id">ID: ${rowData.wpUserId}</span>` : ''}
                            ${conversionInfo}
                        </div>
                    </div>
                `;
            } else {
                // ✅ FIX: Add title attribute to show full guest ID on hover
                visitorHtml = `
                    <div class="visitor-info visitor-guest">
                        <span class="visitor-type-badge guest" title="Guest Visitor">
                            <span class="dashicons dashicons-businessman"></span>
                        </span>
                        <div class="visitor-details">
                            <code class="guest-id" title="${escapeHtml(rowData.guestId)}">${escapeHtml(rowData.guestIdShort)}</code>
                        </div>
                    </div>
                `;
            }

            // Build the row HTML
            const rowHtml = `
                <tr class="session-row" data-session-id="${escapeHtml(rowData.sessionId)}">
                    <td class="session-id-col">
                        <code>${escapeHtml(rowData.sessionIdShort)}</code>
                    </td>
                    <td class="visitor-col">
                        ${visitorHtml}
                    </td>
                    <td class="start-time-col">${escapeHtml(rowData.startTimeFormatted)}</td>
                    <td class="duration-col">${escapeHtml(rowData.durationFormatted)}</td>
                    <td class="engagement-col">
                        <div class="engagement-bar-container">
                            <div class="engagement-bar" style="width: ${rowData.engagementScore}%"></div>
                            <span class="engagement-text">${rowData.engagementScore}%</span>
                        </div>
                    </td>
                    <td class="pages-col">${rowData.pageViews}</td>
                    <td class="products-col">${rowData.productsViewed}</td>
                    <td class="status-col">
                        <span class="status-badge status-${escapeHtml(rowData.status)}">${escapeHtml(rowData.statusLabel)}</span>
                    </td>
                    <td class="actions-col">
                        <button type="button" class="button button-small view-journey-btn" data-session-id="${escapeHtml(rowData.sessionId)}">
                            View Journey
                        </button>
                    </td>
                </tr>
            `;

            tbody.append(rowHtml);
        });

        $('#sessions-table-container').show();
    }

    /**
     * Escape HTML to prevent XSS
     */
    function escapeHtml(text) {
        if (text === null || text === undefined) return '';
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }

    /**
     * Render pagination
     */
    function renderPagination(pagination) {
        const container = $('#pagination-container');
        container.empty();

        if (!pagination || pagination.totalPages <= 1) {
            return;
        }

        let html = '<span class="displaying-num">' + pagination.totalCount + ' sessions</span>';
        html += '<span class="pagination-links">';

        // Previous button
        if (pagination.currentPage > 1) {
            html += '<a class="button pagination-link" data-page="' + (pagination.currentPage - 1) + '">&laquo; Previous</a>';
        }

        // Page numbers (show max 5 pages)
        const startPage = Math.max(1, pagination.currentPage - 2);
        const endPage = Math.min(pagination.totalPages, pagination.currentPage + 2);

        for (let i = startPage; i <= endPage; i++) {
            if (i === pagination.currentPage) {
                html += '<span class="button disabled">' + i + '</span>';
            } else {
                html += '<a class="button pagination-link" data-page="' + i + '">' + i + '</a>';
            }
        }

        // Next button
        if (pagination.currentPage < pagination.totalPages) {
            html += '<a class="button pagination-link" data-page="' + (pagination.currentPage + 1) + '">Next &raquo;</a>';
        }

        html += '</span>';
        container.html(html);
    }

    /**
     * Filter sessions table based on search
     */
    function filterSessionsTable(searchTerm) {
        if (!searchTerm) {
            $('.session-row').show();
            return;
        }

        searchTerm = searchTerm.toLowerCase();
        $('.session-row').each(function() {
            const sessionId = $(this).data('session-id').toLowerCase();
            const text = $(this).text().toLowerCase();

            if (sessionId.includes(searchTerm) || text.includes(searchTerm)) {
                $(this).show();
            } else {
                $(this).hide();
            }
        });
    }

    /**
     * View journey details for a session
     */
    function viewJourneyDetails(sessionId) {
        currentSession = sessionId;
        showJourneyView();
        loadJourneyDetails(sessionId);
    }

    /**
     * Load journey details with retry logic
     */
    function loadJourneyDetails(sessionId, retryCount = 0) {
        // Cancel any existing journey request
        if (activeRequests.journey) {
            activeRequests.journey.abort();
        }

        $('#journey-loading-spinner').show();
        $('#journey-content').hide();

        activeRequests.journey = $.ajax({
            url: ajaxurl,
            method: 'GET',
            timeout: REQUEST_TIMEOUT,
            data: {
                action: 'convertybot_get_session_journey',
                nonce: NONCE,
                sessionId: sessionId
            },
            success: function(response) {
                activeRequests.journey = null;
                $('#journey-loading-spinner').hide();

                if (response.success && response.data) {
                    renderJourneyDetails(response.data);
                    $('#journey-content').fadeIn();
                } else {
                    console.warn('Unexpected response format:', response);
                    showError('Unexpected data format received.');
                }
            },
            error: function(xhr, status, error) {
                activeRequests.journey = null;
                $('#journey-loading-spinner').hide();

                // Don't retry if request was aborted
                if (status === 'abort') {
                    console.log('Journey request aborted');
                    return;
                }

                console.error('Error loading journey details:', error, 'Status:', status);
                console.error('Response:', xhr.responseText);

                // Retry logic for network errors
                if (retryCount < MAX_RETRIES && (status === 'timeout' || status === 'error')) {
                    console.log(`Retrying journey details (attempt ${retryCount + 1}/${MAX_RETRIES})...`);
                    setTimeout(function() {
                        loadJourneyDetails(sessionId, retryCount + 1);
                    }, RETRY_DELAY * (retryCount + 1));
                } else if (xhr.status === 401) {
                    showError('Authentication failed. Please check your API key.');
                } else if (xhr.status === 403) {
                    showError('Access denied. Please check your permissions.');
                } else if (xhr.status === 404) {
                    showError('Session not found. It may have been deleted.');
                } else {
                    showError('Failed to load journey details. Please try again.');
                }
            }
        });
    }

    /**
     * Render journey details
     */
    function renderJourneyDetails(data) {
        // Update session title
        $('#journey-session-title').text('Session: ' + data.sessionId.substring(0, 16) + '...');

        // Update summary
        $('#journey-duration').text(formatDuration(data.duration));
        $('#journey-engagement').text(Math.round(data.overallEngagementScore || 0) + '%');
        $('#journey-pages').text(data.stats.totalPageViews || 0);
        $('#journey-products').text(data.stats.productsViewed || 0);
        $('#journey-status').html('<span class="status-badge status-' + data.status + '">' + capitalizeFirst(data.status) + '</span>');

        // Render timeline
        renderTimeline(data.timeline);

        // Render product engagement
        if (data.productEngagement && data.productEngagement.length > 0) {
            renderProductEngagement(data.productEngagement);
            $('#product-engagement-section').show();
        } else {
            $('#product-engagement-section').hide();
        }

        // Render session metrics
        renderSessionMetrics(data);
    }

    /**
     * Render session metrics section
     */
    function renderSessionMetrics(data) {
        // Conversion status
        const conversionHtml = data.converted
            ? '<span class="status-badge status-converted">✓ Converted</span>'
            : '<span class="status-badge status-abandoned">✗ Not Converted</span>';
        $('#metric-conversion-status').html(conversionHtml);

        // Total interactions
        $('#metric-total-interactions').text(data.stats.totalInteractions || 0);

        // Unique pages
        $('#metric-unique-pages').text(data.stats.uniquePagesVisited || 0);

        // Average time per page
        $('#metric-avg-time-page').text(formatDuration(data.stats.averageTimePerPage || 0));

        // Device type
        $('#metric-device-type').text(capitalizeFirst(data.metadata?.deviceType || 'Unknown'));

        // Referrer
        const referrer = data.metadata?.referrer || 'Direct';
        const referrerDisplay = referrer === 'Direct' ? 'Direct' : (referrer.length > 30 ? referrer.substring(0, 30) + '...' : referrer);
        $('#metric-referrer').text(referrerDisplay).attr('title', referrer);

        $('#session-metrics-section').show();
    }

    /**
     * Render timeline
     */
    function renderTimeline(timeline) {
        const container = $('#journey-timeline');
        container.empty();

        if (!timeline || timeline.length === 0) {
            container.html('<p>No timeline data available</p>');
            return;
        }

        const template = $('#timeline-item-template').html();

        timeline.forEach(function(item) {
            // Filter out empty/whitespace-only insights before checking
            // Handle undefined, null, or empty arrays
            const filteredInsights = (item.insights && Array.isArray(item.insights))
                ? item.insights.filter(function(insight) {
                    return insight && typeof insight === 'string' && insight.trim().length > 0;
                })
                : [];

            const itemData = {
                pageType: item.pageType || 'other',
                pageTypeLabel: getPageTypeLabel(item.pageType),
                timeFormatted: formatTime(item.timestamp),
                url: item.url,
                productName: item.productName || '',
                category: item.category || '',
                timeSpentFormatted: formatDuration(item.timeSpent),
                engagementScore: Math.round(item.engagementScore || 0),
                interactions: item.interactions || { clicks: 0, maxScrollDepth: 0 },
                // Only set insights if we have valid non-empty strings
                insights: filteredInsights.length > 0 ? filteredInsights : null
            };

            let itemHtml = template;

            // Replace simple variables
            itemHtml = itemHtml.replace(/\{\{(\w+)\}\}/g, function(match, key) {
                return itemData[key] !== undefined ? itemData[key] : '';
            });

            // Replace nested variables
            itemHtml = itemHtml.replace(/\{\{interactions\.(\w+)\}\}/g, function(match, key) {
                return itemData.interactions[key] !== undefined ? itemData.interactions[key] : 0;
            });

            // Handle conditionals
            itemHtml = handleHandlebarsConditionals(itemHtml, itemData);

            container.append(itemHtml);
        });
    }

    /**
     * Simple Handlebars-like conditional handler
     */
    function handleHandlebarsConditionals(html, data) {
        // Handle nested {{#if category}} inside productName first
        if (data.productName && data.category) {
            html = html.replace(/(\{\{#if productName\}\}[\s\S]*?)(\{\{#if category\}\})(.*?)(\{\{\/if\}\})([\s\S]*?\{\{\/if\}\})/g,
                function(match, before, ifCat, catContent, endCat, after) {
                    return before + catContent + endCat + after;
                });
        } else if (data.productName && !data.category) {
            html = html.replace(/\{\{#if category\}\}.*?\{\{\/if\}\}/g, '');
        }

        // Handle {{#if productName}}
        html = html.replace(/\{\{#if productName\}\}([\s\S]*?)\{\{\/if\}\}/g, function(match, content) {
            if (data.productName) {
                // Remove any remaining category conditionals
                content = content.replace(/\{\{#if category\}\}|\{\{\/if\}\}/g, '');
                return content;
            }
            return '';
        });

        // Handle {{#if insights}} and {{#each}}
        html = html.replace(/\{\{#if insights\}\}([\s\S]*?)\{\{\/if\}\}/g, function(match, content) {
            // Only render if insights exists AND has items AND is not null
            if (data.insights !== null && data.insights && Array.isArray(data.insights) && data.insights.length > 0) {
                // Handle {{#each insights}}
                content = content.replace(/\{\{#each insights\}\}([\s\S]*?)\{\{\/each\}\}/g, function(match, itemContent) {
                    return data.insights.map(function(insight) {
                        // Only render if insight text is not empty
                        if (insight && insight.trim()) {
                            return itemContent.replace(/\{\{this\}\}/g, insight);
                        }
                        return '';
                    }).join('');
                });
                return content;
            }
            // Return empty string to completely remove the section
            return '';
        });

        // Clean up any remaining template syntax
        html = html.replace(/\{\{#if \w+\}\}/g, '');
        html = html.replace(/\{\{\/if\}\}/g, '');
        html = html.replace(/\{\{#each \w+\}\}/g, '');
        html = html.replace(/\{\{\/each\}\}/g, '');

        return html;
    }

    /**
     * Render product engagement
     */
    function renderProductEngagement(products) {
        const container = $('#product-engagement-list');
        container.empty();

        products.forEach(function(product) {
            const card = $('<div class="product-card"></div>');

            const header = $('<div class="product-card-header"></div>');
            header.append('<div class="product-name">' + escapeHtml(product.productName) + '</div>');
            if (product.category) {
                header.append('<div class="product-category">' + escapeHtml(product.category) + '</div>');
            }
            header.append('<div class="product-engagement-score">' + Math.round(product.engagementScore || 0) + '%</div>');

            const metrics = $('<ul class="product-metrics-list"></ul>');
            metrics.append('<li><span class="metric-label">Time Spent:</span><span class="metric-value">' + formatDuration(product.timeSpent) + '</span></li>');
            metrics.append('<li><span class="metric-label">Views:</span><span class="metric-value">' + product.viewCount + '</span></li>');
            metrics.append('<li><span class="metric-label">Clicks:</span><span class="metric-value">' + (product.interactions?.clicks || 0) + '</span></li>');
            metrics.append('<li><span class="metric-label">Add to Cart:</span><span class="metric-value">' + (product.interactions?.addToCartAttempts || 0) + '</span></li>');

            // Determine product status: converted > purchased > added to cart > abandoned
            let statusHtml = '';
            if (product.converted || product.purchased) {
                statusHtml = '<span class="status-badge status-converted">✓ Purchased</span>';
            } else if (product.addedToCart || (product.interactions?.addToCartAttempts > 0)) {
                statusHtml = '<span class="status-badge status-active">In Cart</span>';
            } else if (product.abandoned) {
                statusHtml = '<span class="status-badge status-abandoned">Abandoned</span>';
            } else {
                statusHtml = '<span class="status-badge status-active">Viewed</span>';
            }
            metrics.append('<li><span class="metric-label">Status:</span><span class="metric-value">' + statusHtml + '</span></li>');

            card.append(header);
            card.append(metrics);
            container.append(card);
        });
    }

    /**
     * Export sessions to CSV
     */
    function exportSessions() {
        if (!sessionsData || !sessionsData.sessions || sessionsData.sessions.length === 0) {
            alert('No sessions to export');
            return;
        }

        // Build CSV content
        let csv = 'Session ID,Guest ID,Start Time,Duration (s),Engagement Score,Pages,Products,Status\n';

        sessionsData.sessions.forEach(function(session) {
            csv += [
                session.sessionId,
                session.guestId || 'N/A',
                session.startTime,
                session.duration,
                Math.round(session.engagementScore || 0),
                session.pageViews || 0,
                session.productsViewed || 0,
                session.status || 'unknown'
            ].join(',') + '\n';
        });

        // Download CSV
        const blob = new Blob([csv], { type: 'text/csv' });
        const url = window.URL.createObjectURL(blob);
        const a = document.createElement('a');
        a.href = url;
        a.download = 'visitor-sessions-' + new Date().toISOString().split('T')[0] + '.csv';
        document.body.appendChild(a);
        a.click();
        document.body.removeChild(a);
        window.URL.revokeObjectURL(url);

        showSuccess('Sessions exported successfully!');
    }

    /**
     * Show sessions list view
     */
    function showSessionsList() {
        $('#sessions-list-view').show();
        $('#journey-detail-view').hide();
    }

    /**
     * Show journey detail view
     */
    function showJourneyView() {
        $('#sessions-list-view').hide();
        $('#journey-detail-view').show();
    }

    /**
     * Show loading spinner
     */
    function showLoading() {
        $('#loading-spinner').show();
        $('#sessions-table-container').hide();
    }

    /**
     * Hide loading spinner
     */
    function hideLoading() {
        $('#loading-spinner').hide();
    }

    /**
     * Show empty state
     */
    function showEmptyState() {
        $('#empty-state').show();
        $('#sessions-table-container').hide();
    }

    /**
     * Hide empty state
     */
    function hideEmptyState() {
        $('#empty-state').hide();
    }

    /**
     * Show error message with better UI
     */
    function showError(message) {
        // Remove existing error notices
        $('.error-notice').remove();

        // Create a styled error notice
        const notice = $('<div class="notice notice-error error-notice is-dismissible"><p><strong>Error:</strong> ' + escapeHtml(message) + '</p></div>');
        $('.convertybot-visitor-journeys').prepend(notice);

        // Make dismissible
        notice.find('.notice-dismiss').on('click', function() {
            notice.fadeOut(function() { $(this).remove(); });
        });

        // Auto-dismiss after 10 seconds
        setTimeout(function() {
            notice.fadeOut(function() { $(this).remove(); });
        }, 10000);

        // Also log to console for debugging
        console.error('User Error:', message);
    }

    /**
     * Show success message
     */
    function showSuccess(message) {
        // Simple notification - can be enhanced
        const notice = $('<div class="notice notice-success is-dismissible"><p>' + message + '</p></div>');
        $('.convertybot-visitor-journeys').prepend(notice);
        setTimeout(function() {
            notice.fadeOut(function() { $(this).remove(); });
        }, 3000);
    }

    /**
     * Utility: Format date/time
     */
    function formatDateTime(dateString) {
        if (!dateString) return 'N/A';
        const date = new Date(dateString);
        return date.toLocaleString();
    }

    /**
     * Utility: Format time only
     */
    function formatTime(dateString) {
        if (!dateString) return 'N/A';
        const date = new Date(dateString);
        return date.toLocaleTimeString();
    }

    /**
     * Utility: Format duration in seconds
     */
    function formatDuration(seconds) {
        if (!seconds || seconds < 0) return '0s';

        const hours = Math.floor(seconds / 3600);
        const minutes = Math.floor((seconds % 3600) / 60);
        const secs = Math.floor(seconds % 60);

        const parts = [];
        if (hours > 0) parts.push(hours + 'h');
        if (minutes > 0) parts.push(minutes + 'm');
        if (secs > 0 || parts.length === 0) parts.push(secs + 's');

        return parts.join(' ');
    }

    /**
     * Utility: Capitalize first letter
     */
    function capitalizeFirst(str) {
        if (!str) return '';
        return str.charAt(0).toUpperCase() + str.slice(1);
    }

    /**
     * Utility: Get page type label
     */
    function getPageTypeLabel(pageType) {
        const labels = {
            'product': 'Product Page',
            'cart': 'Shopping Cart',
            'checkout': 'Checkout',
            'other': 'Page View'
        };
        return labels[pageType] || 'Page View';
    }

    /**
     * Utility: Escape HTML
     */
    function escapeHtml(text) {
        if (!text) return '';
        const map = {
            '&': '&amp;',
            '<': '&lt;',
            '>': '&gt;',
            '"': '&quot;',
            "'": '&#039;'
        };
        return text.replace(/[&<>"']/g, function(m) { return map[m]; });
    }

    // Initialize when document is ready
    $(document).ready(function() {
        init();
    });

})(jQuery);
