/**
 * Real-time WebSocket Connection Manager
 * Manages WebSocket connections for live analytics updates
 */

class AnalyticsWebSocketManager {
    constructor(config = {}) {
        this.config = {
            url: window.convertyBotFrontend?.websocketUrl || null,
            fallbackUrl: window.convertyBotFrontend?.fallbackWebsocketUrl || null,
            reconnectAttempts: 5,
            reconnectDelay: 2000,
            maxReconnectDelay: 30000,
            heartbeatInterval: 30000,
            messageTimeout: 10000,
            enableFallback: true,
            enableCompression: true,
            protocols: ['analytics-v1'],
            ...config
        };

        this.socket = null;
        this.connectionState = 'disconnected';
        this.reconnectCount = 0;
        this.heartbeatTimer = null;
        this.messageQueue = [];
        this.pendingMessages = new Map();
        this.subscribers = new Map();
        this.metrics = {
            messagesReceived: 0,
            messagesSent: 0,
            reconnections: 0,
            lastConnected: null,
            lastDisconnected: null,
            averageLatency: 0,
            connectionDuration: 0
        };

        this.eventHandlers = {
            onConnect: () => {},
            onDisconnect: () => {},
            onReconnect: () => {},
            onMessage: () => {},
            onError: () => {},
            onSubscriptionUpdate: () => {}
        };

        this.init();
    }

    /**
     * Initialize the WebSocket manager
     */
    init() {
        if (!this.config.url) {
            console.warn('WebSocket URL not configured, falling back to polling');
            this.enableFallbackMode();
            return;
        }

        this.connect();
        this.setupVisibilityHandling();
        this.setupPerformanceMonitoring();
    }

    /**
     * Establish WebSocket connection
     */
    connect() {
        if (this.socket && this.socket.readyState === WebSocket.OPEN) {
            console.log('WebSocket already connected');
            return;
        }

        this.connectionState = 'connecting';
        this.notifyStateChange('connecting');

        try {
            const url = new URL(this.config.url);
            
            // Add authentication parameters
            url.searchParams.set('nonce', window.convertyBotFrontend?.nonce || '');
            url.searchParams.set('user_id', this.getUserId());
            url.searchParams.set('client_id', this.getClientId());

            console.log('Connecting to WebSocket:', url.toString());

            this.socket = new WebSocket(
                url.toString(), 
                this.config.protocols
            );

            this.setupSocketEventHandlers();

        } catch (error) {
            console.error('Failed to create WebSocket connection:', error);
            this.handleConnectionError(error);
        }
    }

    /**
     * Setup WebSocket event handlers
     */
    setupSocketEventHandlers() {
        this.socket.onopen = (event) => {
            console.log('WebSocket connected');
            this.connectionState = 'connected';
            this.metrics.lastConnected = new Date();
            this.reconnectCount = 0;
            
            this.startHeartbeat();
            this.processMessageQueue();
            this.notifyStateChange('connected');
            this.eventHandlers.onConnect(event);

            // Subscribe to default channels
            this.subscribeToDefaultChannels();
        };

        this.socket.onmessage = (event) => {
            this.handleMessage(event);
        };

        this.socket.onclose = (event) => {
            console.log('WebSocket connection closed:', event.code, event.reason);
            this.connectionState = 'disconnected';
            this.metrics.lastDisconnected = new Date();
            
            this.stopHeartbeat();
            this.notifyStateChange('disconnected', event);
            this.eventHandlers.onDisconnect(event);

            // Attempt reconnection unless it was a clean close
            if (!event.wasClean && this.shouldReconnect()) {
                this.scheduleReconnection();
            }
        };

        this.socket.onerror = (error) => {
            console.error('WebSocket error:', error);
            this.eventHandlers.onError(error);
            this.handleConnectionError(error);
        };
    }

    /**
     * Handle incoming WebSocket messages
     */
    handleMessage(event) {
        try {
            const message = JSON.parse(event.data);
            this.metrics.messagesReceived++;

            // Handle different message types
            switch (message.type) {
                case 'heartbeat':
                    this.handleHeartbeat(message);
                    break;
                case 'analytics_update':
                    this.handleAnalyticsUpdate(message);
                    break;
                case 'subscription_data':
                    this.handleSubscriptionData(message);
                    break;
                case 'error':
                    this.handleServerError(message);
                    break;
                case 'system':
                    this.handleSystemMessage(message);
                    break;
                default:
                    console.log('Unknown message type:', message.type);
            }

            // Handle message acknowledgments
            if (message.id && this.pendingMessages.has(message.id)) {
                const pendingMessage = this.pendingMessages.get(message.id);
                clearTimeout(pendingMessage.timeout);
                this.pendingMessages.delete(message.id);
                
                if (pendingMessage.resolve) {
                    pendingMessage.resolve(message);
                }
            }

            this.eventHandlers.onMessage(message);

        } catch (error) {
            console.error('Error parsing WebSocket message:', error, event.data);
        }
    }

    /**
     * Handle heartbeat messages for latency calculation
     */
    handleHeartbeat(message) {
        if (message.timestamp) {
            const latency = Date.now() - message.timestamp;
            this.updateAverageLatency(latency);
        }

        // Send heartbeat response
        this.send({
            type: 'heartbeat_response',
            timestamp: Date.now()
        });
    }

    /**
     * Handle analytics update messages
     */
    handleAnalyticsUpdate(message) {
        const { metric, value, timestamp, context } = message.data || {};

        if (metric) {
            // Notify all subscribers interested in this metric
            this.notifySubscribers('analytics_update', {
                metric,
                value,
                timestamp,
                context
            });

            // Update dashboard if it exists
            if (window.aiAnalyticsDashboard) {
                window.aiAnalyticsDashboard.handleRealTimeUpdate(message.data);
            }
        }
    }

    /**
     * Handle subscription data messages
     */
    handleSubscriptionData(message) {
        const { channel, data, timestamp } = message;

        if (channel) {
            this.notifySubscribers(channel, data, timestamp);
            this.eventHandlers.onSubscriptionUpdate(channel, data);
        }
    }

    /**
     * Handle server error messages
     */
    handleServerError(message) {
        console.error('Server error:', message.error);
        
        if (message.code === 'AUTHENTICATION_FAILED') {
            // Try to refresh authentication
            this.refreshAuthentication();
        } else if (message.code === 'RATE_LIMITED') {
            // Implement backoff strategy
            this.implementRateLimit(message.retryAfter);
        }
    }

    /**
     * Handle system messages
     */
    handleSystemMessage(message) {
        const { action, data } = message;

        switch (action) {
            case 'server_restart':
                console.log('Server restart detected, will reconnect');
                this.scheduleReconnection(5000); // Wait 5 seconds
                break;
            case 'maintenance_mode':
                console.log('Server entering maintenance mode');
                this.enableFallbackMode();
                break;
            case 'update_config':
                this.updateConfig(data);
                break;
        }
    }

    /**
     * Send message through WebSocket
     */
    send(message, expectResponse = false) {
        return new Promise((resolve, reject) => {
            if (this.connectionState !== 'connected') {
                if (this.config.enableFallback) {
                    this.messageQueue.push({ message, resolve, reject });
                    return;
                } else {
                    reject(new Error('WebSocket not connected'));
                    return;
                }
            }

            try {
                // Add message ID if response is expected
                if (expectResponse) {
                    message.id = this.generateMessageId();
                    
                    // Set timeout for response
                    const timeout = setTimeout(() => {
                        this.pendingMessages.delete(message.id);
                        reject(new Error('Message timeout'));
                    }, this.config.messageTimeout);

                    this.pendingMessages.set(message.id, {
                        resolve,
                        reject,
                        timeout
                    });
                }

                const messageString = JSON.stringify(message);
                this.socket.send(messageString);
                this.metrics.messagesSent++;

                if (!expectResponse) {
                    resolve(true);
                }

            } catch (error) {
                reject(error);
            }
        });
    }

    /**
     * Subscribe to a data channel
     */
    subscribe(channel, callback, options = {}) {
        const subscriptionId = this.generateSubscriptionId();
        
        const subscription = {
            id: subscriptionId,
            channel,
            callback,
            options,
            active: true,
            createdAt: new Date()
        };

        // Store subscription
        if (!this.subscribers.has(channel)) {
            this.subscribers.set(channel, new Map());
        }
        this.subscribers.get(channel).set(subscriptionId, subscription);

        // Send subscription request to server
        this.send({
            type: 'subscribe',
            channel,
            subscription_id: subscriptionId,
            options
        }).catch(error => {
            console.error('Failed to subscribe to channel:', channel, error);
        });

        return subscriptionId;
    }

    /**
     * Unsubscribe from a data channel
     */
    unsubscribe(subscriptionId) {
        // Find and remove subscription
        for (const [channel, subscriptions] of this.subscribers.entries()) {
            if (subscriptions.has(subscriptionId)) {
                const subscription = subscriptions.get(subscriptionId);
                subscriptions.delete(subscriptionId);

                // If no more subscribers for this channel, unsubscribe from server
                if (subscriptions.size === 0) {
                    this.send({
                        type: 'unsubscribe',
                        channel,
                        subscription_id: subscriptionId
                    }).catch(error => {
                        console.error('Failed to unsubscribe from channel:', channel, error);
                    });

                    this.subscribers.delete(channel);
                }

                return true;
            }
        }

        return false;
    }

    /**
     * Notify subscribers of new data
     */
    notifySubscribers(channel, data, timestamp = null) {
        const channelSubscribers = this.subscribers.get(channel);
        if (!channelSubscribers) return;

        channelSubscribers.forEach(subscription => {
            if (subscription.active) {
                try {
                    subscription.callback(data, timestamp, channel);
                } catch (error) {
                    console.error('Subscription callback error:', error);
                }
            }
        });
    }

    /**
     * Subscribe to default analytics channels
     */
    subscribeToDefaultChannels() {
        const defaultChannels = [
            'real_time_metrics',
            'activity_feed',
            'conversion_updates',
            'ai_performance',
            'system_alerts'
        ];

        defaultChannels.forEach(channel => {
            this.subscribe(channel, (data) => {
                console.log(`Received data for ${channel}:`, data);
            });
        });
    }

    /**
     * Start heartbeat mechanism
     */
    startHeartbeat() {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
        }

        this.heartbeatTimer = setInterval(() => {
            this.send({
                type: 'heartbeat',
                timestamp: Date.now()
            }).catch(error => {
                console.error('Heartbeat failed:', error);
            });
        }, this.config.heartbeatInterval);
    }

    /**
     * Stop heartbeat mechanism
     */
    stopHeartbeat() {
        if (this.heartbeatTimer) {
            clearInterval(this.heartbeatTimer);
            this.heartbeatTimer = null;
        }
    }

    /**
     * Process queued messages when connection is restored
     */
    processMessageQueue() {
        while (this.messageQueue.length > 0) {
            const { message, resolve, reject } = this.messageQueue.shift();
            
            this.send(message)
                .then(resolve)
                .catch(reject);
        }
    }

    /**
     * Determine if reconnection should be attempted
     */
    shouldReconnect() {
        return this.reconnectCount < this.config.reconnectAttempts &&
               !document.hidden && // Don't reconnect if tab is hidden
               navigator.onLine; // Don't reconnect if offline
    }

    /**
     * Schedule reconnection attempt
     */
    scheduleReconnection(delay = null) {
        if (!this.shouldReconnect()) {
            console.log('Max reconnection attempts reached or conditions not met');
            this.enableFallbackMode();
            return;
        }

        const reconnectDelay = delay || Math.min(
            this.config.reconnectDelay * Math.pow(2, this.reconnectCount),
            this.config.maxReconnectDelay
        );

        console.log(`Scheduling reconnection in ${reconnectDelay}ms (attempt ${this.reconnectCount + 1})`);

        setTimeout(() => {
            this.reconnectCount++;
            this.metrics.reconnections++;
            this.connect();
            this.eventHandlers.onReconnect(this.reconnectCount);
        }, reconnectDelay);
    }

    /**
     * Handle connection errors
     */
    handleConnectionError(error) {
        console.error('WebSocket connection error:', error);
        
        // Try fallback URL if available
        if (this.config.fallbackUrl && this.config.url !== this.config.fallbackUrl) {
            console.log('Trying fallback WebSocket URL');
            this.config.url = this.config.fallbackUrl;
            this.scheduleReconnection(1000);
        } else if (this.config.enableFallback) {
            this.enableFallbackMode();
        }
    }

    /**
     * Enable fallback polling mode
     */
    enableFallbackMode() {
        console.log('Enabling fallback polling mode');
        this.connectionState = 'fallback';
        this.notifyStateChange('fallback');

        // Start polling for updates
        this.startFallbackPolling();
    }

    /**
     * Start fallback polling mechanism
     */
    startFallbackPolling() {
        if (this.fallbackTimer) {
            clearInterval(this.fallbackTimer);
        }

        this.fallbackTimer = setInterval(async () => {
            try {
                const response = await fetch(this.config.fallbackPollingUrl || window.ajaxurl, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: new URLSearchParams({
                        action: 'convertybot_poll_updates',
                        nonce: window.convertyBotFrontend?.nonce || '',
                        last_update: this.lastPollUpdate || 0
                    })
                });

                const data = await response.json();
                
                if (data.success && data.updates) {
                    data.updates.forEach(update => {
                        this.handleAnalyticsUpdate({ data: update });
                    });
                    
                    this.lastPollUpdate = data.timestamp;
                }

            } catch (error) {
                console.error('Fallback polling error:', error);
            }
        }, 10000); // Poll every 10 seconds
    }

    /**
     * Setup visibility handling to pause/resume connection
     */
    setupVisibilityHandling() {
        document.addEventListener('visibilitychange', () => {
            if (document.hidden) {
                // Page is hidden, reduce activity
                this.pauseConnection();
            } else {
                // Page is visible, resume full activity
                this.resumeConnection();
            }
        });

        // Handle online/offline events
        window.addEventListener('online', () => {
            console.log('Network connection restored');
            if (this.connectionState === 'disconnected') {
                this.connect();
            }
        });

        window.addEventListener('offline', () => {
            console.log('Network connection lost');
            this.pauseConnection();
        });
    }

    /**
     * Pause connection activities
     */
    pauseConnection() {
        this.stopHeartbeat();
        
        if (this.fallbackTimer) {
            clearInterval(this.fallbackTimer);
        }
    }

    /**
     * Resume connection activities
     */
    resumeConnection() {
        if (this.connectionState === 'connected') {
            this.startHeartbeat();
        } else if (this.connectionState === 'fallback') {
            this.startFallbackPolling();
        } else {
            this.connect();
        }
    }

    /**
     * Setup performance monitoring
     */
    setupPerformanceMonitoring() {
        // Monitor connection performance
        setInterval(() => {
            if (this.connectionState === 'connected' && this.metrics.lastConnected) {
                this.metrics.connectionDuration = Date.now() - this.metrics.lastConnected;
            }
        }, 60000); // Update every minute
    }

    /**
     * Update average latency calculation
     */
    updateAverageLatency(latency) {
        if (this.metrics.averageLatency === 0) {
            this.metrics.averageLatency = latency;
        } else {
            // Exponential moving average
            this.metrics.averageLatency = (this.metrics.averageLatency * 0.9) + (latency * 0.1);
        }
    }

    /**
     * Refresh authentication tokens
     */
    async refreshAuthentication() {
        try {
            const response = await fetch(window.ajaxurl, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: new URLSearchParams({
                    action: 'convertybot_refresh_websocket_auth',
                    nonce: window.convertyBotFrontend?.nonce || ''
                })
            });

            const data = await response.json();
            
            if (data.success) {
                // Update authentication and reconnect
                this.config.url = data.websocket_url;
                this.reconnect();
            } else {
                console.error('Failed to refresh authentication');
                this.enableFallbackMode();
            }

        } catch (error) {
            console.error('Authentication refresh error:', error);
            this.enableFallbackMode();
        }
    }

    /**
     * Implement rate limiting backoff
     */
    implementRateLimit(retryAfter) {
        const delay = (retryAfter || 60) * 1000; // Convert to milliseconds
        console.log(`Rate limited, waiting ${delay}ms before retry`);
        
        this.pauseConnection();
        setTimeout(() => {
            this.resumeConnection();
        }, delay);
    }

    /**
     * Update configuration dynamically
     */
    updateConfig(newConfig) {
        Object.assign(this.config, newConfig);
        console.log('Configuration updated:', newConfig);
    }

    /**
     * Notify state change to subscribers
     */
    notifyStateChange(state, event = null) {
        const stateChangeEvent = new CustomEvent('websocket-state-change', {
            detail: {
                state,
                previousState: this.connectionState,
                event,
                metrics: this.getMetrics()
            }
        });

        document.dispatchEvent(stateChangeEvent);
    }

    /**
     * Get current connection metrics
     */
    getMetrics() {
        return {
            ...this.metrics,
            connectionState: this.connectionState,
            reconnectCount: this.reconnectCount,
            activeSubscriptions: this.getTotalSubscriptions(),
            queuedMessages: this.messageQueue.length,
            pendingMessages: this.pendingMessages.size
        };
    }

    /**
     * Get total number of active subscriptions
     */
    getTotalSubscriptions() {
        let total = 0;
        this.subscribers.forEach(subscriptions => {
            total += subscriptions.size;
        });
        return total;
    }

    /**
     * Reconnect with current configuration
     */
    reconnect() {
        this.disconnect();
        setTimeout(() => {
            this.connect();
        }, 1000);
    }

    /**
     * Disconnect WebSocket
     */
    disconnect() {
        if (this.socket) {
            this.socket.close(1000, 'Manual disconnect');
            this.socket = null;
        }

        this.stopHeartbeat();
        
        if (this.fallbackTimer) {
            clearInterval(this.fallbackTimer);
        }

        this.connectionState = 'disconnected';
    }

    /**
     * Add event handler
     */
    on(event, handler) {
        if (this.eventHandlers.hasOwnProperty(`on${event.charAt(0).toUpperCase() + event.slice(1)}`)) {
            this.eventHandlers[`on${event.charAt(0).toUpperCase() + event.slice(1)}`] = handler;
        } else {
            console.warn(`Unknown event type: ${event}`);
        }
    }

    /**
     * Get user ID for authentication
     */
    getUserId() {
        return window.convertyBotFrontend?.userId || 
               localStorage.getItem('convertybot_user_id') || 
               'anonymous';
    }

    /**
     * Get client ID for session tracking
     */
    getClientId() {
        let clientId = sessionStorage.getItem('convertybot_client_id');
        if (!clientId) {
            clientId = 'client_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
            sessionStorage.setItem('convertybot_client_id', clientId);
        }
        return clientId;
    }

    /**
     * Generate unique message ID
     */
    generateMessageId() {
        return 'msg_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    /**
     * Generate unique subscription ID
     */
    generateSubscriptionId() {
        return 'sub_' + Date.now() + '_' + Math.random().toString(36).substr(2, 9);
    }

    /**
     * Get connection status information
     */
    getConnectionInfo() {
        return {
            state: this.connectionState,
            url: this.config.url,
            protocols: this.config.protocols,
            metrics: this.getMetrics(),
            subscriptions: Array.from(this.subscribers.keys()),
            lastError: this.lastError
        };
    }

    /**
     * Clean up resources
     */
    destroy() {
        this.disconnect();
        
        // Clear all subscriptions
        this.subscribers.clear();
        
        // Clear pending messages
        this.pendingMessages.forEach(pending => {
            clearTimeout(pending.timeout);
            if (pending.reject) {
                pending.reject(new Error('Connection destroyed'));
            }
        });
        this.pendingMessages.clear();
        
        // Clear message queue
        this.messageQueue = [];
        
        console.log('WebSocket manager destroyed');
    }
}

// Auto-initialize WebSocket manager when DOM is ready
document.addEventListener('DOMContentLoaded', () => {
    if (window.convertyBotFrontend?.websocketEnabled) {
        window.analyticsWebSocket = new AnalyticsWebSocketManager();
        
        // Expose connection info to debug console
        window.wsDebug = {
            getInfo: () => window.analyticsWebSocket.getConnectionInfo(),
            getMetrics: () => window.analyticsWebSocket.getMetrics(),
            subscribe: (channel, callback) => window.analyticsWebSocket.subscribe(channel, callback),
            unsubscribe: (id) => window.analyticsWebSocket.unsubscribe(id),
            reconnect: () => window.analyticsWebSocket.reconnect(),
            disconnect: () => window.analyticsWebSocket.disconnect()
        };
    }
});

// Export for global access
window.AnalyticsWebSocketManager = AnalyticsWebSocketManager;