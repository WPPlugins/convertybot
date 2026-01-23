/**
 * Service Worker for ConvertyBot Chatbot PWA
 * Features: Offline support, Background sync, Push notifications,
 * Cache management, Performance optimization
 */

const CACHE_NAME = 'convertybot-chatbot-v1.0.0';
const OFFLINE_URL = '/offline.html';

// Assets to cache for offline functionality
const STATIC_CACHE_ASSETS = [
    '/',
    '/offline.html',
    'assets/css/frontend-enhanced.css',
    'assets/js/frontend-enhanced.js',
    'assets/icons/icon-192x192.png',
    'assets/icons/icon-512x512.png'
];

// API endpoints to cache
const API_CACHE_PATTERNS = [
    /\/wp-json\/convertybot\/v1\//,
    /\/wp-admin\/admin-ajax\.php/
];

// Network-first patterns (always try network first)
const NETWORK_FIRST_PATTERNS = [
    /\/wp-json\/convertybot\/v1\/chat/,
    /\/wp-admin\/admin-ajax\.php.*convertybot_/
];

// Cache-first patterns (serve from cache if available)
const CACHE_FIRST_PATTERNS = [
    /\.(?:js|css|png|jpg|jpeg|svg|gif|woff|woff2|ttf|eot)$/,
    /\/wp-content\/uploads\//
];

/**
 * Service Worker Installation
 */
self.addEventListener('install', (event) => {
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => {
                return cache.addAll(STATIC_CACHE_ASSETS);
            })
            .then(() => {
                return self.skipWaiting();
            })
            .catch((error) => {
                console.error('Service Worker: Installation failed', error);
            })
    );
});

/**
 * Service Worker Activation
 */
self.addEventListener('activate', (event) => {
    event.waitUntil(
        Promise.all([
            // Clean up old caches
            caches.keys().then((cacheNames) => {
                return Promise.all(
                    cacheNames
                        .filter((cacheName) => cacheName !== CACHE_NAME)
                        .map((cacheName) => {
                            return caches.delete(cacheName);
                        })
                );
            }),
            // Take control of all clients
            self.clients.claim()
        ])
    );
});

/**
 * Fetch Event Handler
 */
self.addEventListener('fetch', (event) => {
    const { request } = event;
    const { url, method } = request;
    
    // Only handle GET requests
    if (method !== 'GET') {
        return;
    }
    
    // Skip cross-origin requests
    if (!url.startsWith(self.location.origin)) {
        return;
    }
    
    // Determine caching strategy
    if (isNetworkFirstPattern(url)) {
        event.respondWith(networkFirst(request));
    } else if (isCacheFirstPattern(url)) {
        event.respondWith(cacheFirst(request));
    } else if (isAPIRequest(url)) {
        event.respondWith(staleWhileRevalidate(request));
    } else {
        event.respondWith(networkFirst(request));
    }
});

/**
 * Network-first strategy
 * Try network first, fallback to cache if network fails
 */
async function networkFirst(request) {
    try {
        const networkResponse = await fetch(request);
        
        if (networkResponse.ok) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, networkResponse.clone());
        }
        
        return networkResponse;
    } catch (error) {
        const cachedResponse = await caches.match(request);
        if (cachedResponse) {
            return cachedResponse;
        }
        
        // If it's a navigation request, return offline page
        if (request.mode === 'navigate') {
            const offlineResponse = await caches.match(OFFLINE_URL);
            if (offlineResponse) {
                return offlineResponse;
            }
        }
        
        throw error;
    }
}

/**
 * Cache-first strategy
 * Serve from cache if available, otherwise fetch from network
 */
async function cacheFirst(request) {
    const cachedResponse = await caches.match(request);
    
    if (cachedResponse) {
        return cachedResponse;
    }
    
    try {
        const networkResponse = await fetch(request);
        
        if (networkResponse.ok) {
            const cache = await caches.open(CACHE_NAME);
            cache.put(request, networkResponse.clone());
        }
        
        return networkResponse;
    } catch (error) {
        throw error;
    }
}

/**
 * Stale-while-revalidate strategy
 * Serve from cache immediately, update cache in background
 */
async function staleWhileRevalidate(request) {
    const cachedResponse = await caches.match(request);
    
    // Fetch from network in parallel
    const fetchPromise = fetch(request).then((networkResponse) => {
        if (networkResponse.ok) {
            const cache = caches.open(CACHE_NAME);
            cache.then((c) => c.put(request, networkResponse.clone()));
        }
        return networkResponse;
    }).catch((error) => {
        // Network update failed
    });
    
    // Return cached version immediately if available
    if (cachedResponse) {
        return cachedResponse;
    }
    
    // Otherwise wait for network response
    return fetchPromise;
}

/**
 * Pattern matching helpers
 */
function isNetworkFirstPattern(url) {
    return NETWORK_FIRST_PATTERNS.some(pattern => pattern.test(url));
}

function isCacheFirstPattern(url) {
    return CACHE_FIRST_PATTERNS.some(pattern => pattern.test(url));
}

function isAPIRequest(url) {
    return API_CACHE_PATTERNS.some(pattern => pattern.test(url));
}

/**
 * Background Sync for offline message queue
 */
self.addEventListener('sync', (event) => {
    if (event.tag === 'background-message-sync') {
        event.waitUntil(syncPendingMessages());
    }
});

/**
 * Sync pending messages when connection is restored
 */
async function syncPendingMessages() {
    try {
        // Get pending messages from IndexedDB
        const pendingMessages = await getPendingMessages();

        if (pendingMessages.length === 0) {
            return;
        }

        // Send each message
        for (const message of pendingMessages) {
            try {
                const response = await fetch(message.url, {
                    method: 'POST',
                    headers: message.headers,
                    body: message.body
                });

                if (response.ok) {
                    await removePendingMessage(message.id);
                }
            } catch (error) {
                // Error syncing message
            }
        }

        // Notify clients about sync completion
        const clients = await self.clients.matchAll();
        clients.forEach(client => {
            client.postMessage({
                type: 'BACKGROUND_SYNC_COMPLETE',
                syncedCount: pendingMessages.length
            });
        });

    } catch (error) {
        console.error('Service Worker: Background sync failed', error);
    }
}

/**
 * Push notification handling
 */
self.addEventListener('push', (event) => {
    const options = {
        body: 'You have a new message from AI Assistant',
        icon: 'assets/icons/icon-192x192.png',
        badge: 'assets/icons/badge-72x72.png',
        tag: 'ai-assistant-message',
        data: {},
        actions: [
            {
                action: 'open-chat',
                title: 'Open Chat'
            },
            {
                action: 'dismiss',
                title: 'Dismiss'
            }
        ],
        requireInteraction: true,
        timestamp: Date.now()
    };
    
    if (event.data) {
        try {
            const data = event.data.json();
            options.body = data.message || options.body;
            options.data = data;
            
            if (data.title) {
                options.title = data.title;
            }
        } catch (error) {
            // Error parsing push data
        }
    }
    
    event.waitUntil(
        self.registration.showNotification('ConvertyBot', options)
    );
});

/**
 * Notification click handling
 */
self.addEventListener('notificationclick', (event) => {
    event.notification.close();
    
    if (event.action === 'open-chat') {
        event.waitUntil(
            clients.matchAll().then((clients) => {
                // Check if there's already an open window/tab
                const existingClient = clients.find(client => 
                    client.url.includes(self.location.origin) && 'focus' in client
                );
                
                if (existingClient) {
                    existingClient.focus();
                    existingClient.postMessage({
                        type: 'OPEN_CHAT_FROM_NOTIFICATION',
                        data: event.notification.data
                    });
                } else {
                    self.clients.openWindow(`${self.location.origin}?open_chat=1`);
                }
            })
        );
    }
});

/**
 * IndexedDB operations for offline message queue
 */
function openDB() {
    return new Promise((resolve, reject) => {
        const request = indexedDB.open('convertybot-offline', 1);
        
        request.onerror = () => reject(request.error);
        request.onsuccess = () => resolve(request.result);
        
        request.onupgradeneeded = (event) => {
            const db = event.target.result;
            
            if (!db.objectStoreNames.contains('messages')) {
                const store = db.createObjectStore('messages', { keyPath: 'id' });
                store.createIndex('timestamp', 'timestamp', { unique: false });
            }
        };
    });
}

async function getPendingMessages() {
    try {
        const db = await openDB();
        const transaction = db.transaction(['messages'], 'readonly');
        const store = transaction.objectStore('messages');
        
        return new Promise((resolve, reject) => {
            const request = store.getAll();
            request.onerror = () => reject(request.error);
            request.onsuccess = () => resolve(request.result);
        });
    } catch (error) {
        return [];
    }
}

async function removePendingMessage(messageId) {
    try {
        const db = await openDB();
        const transaction = db.transaction(['messages'], 'readwrite');
        const store = transaction.objectStore('messages');
        
        return new Promise((resolve, reject) => {
            const request = store.delete(messageId);
            request.onerror = () => reject(request.error);
            request.onsuccess = () => resolve();
        });
    } catch (error) {
        // Error removing pending message
    }
}

/**
 * Handle messages from the main thread
 */
self.addEventListener('message', (event) => {
    const { type, data } = event.data;
    
    switch (type) {
        case 'SKIP_WAITING':
            self.skipWaiting();
            break;
            
        case 'CACHE_URLS':
            if (data && data.urls) {
                cacheUrls(data.urls);
            }
            break;
            
        case 'CLEAR_CACHE':
            clearCache();
            break;
            
        default:
            // Unknown message type
    }
});

/**
 * Cache specific URLs
 */
async function cacheUrls(urls) {
    try {
        const cache = await caches.open(CACHE_NAME);
        await cache.addAll(urls);
    } catch (error) {
        // Error caching URLs
    }
}

/**
 * Clear all caches
 */
async function clearCache() {
    try {
        const cacheNames = await caches.keys();
        await Promise.all(
            cacheNames.map(cacheName => caches.delete(cacheName))
        );
    } catch (error) {
        // Error clearing caches
    }
}

/**
 * Cleanup old data periodically
 */
function cleanupOldData() {
    // Remove cached responses older than 7 days
    const MAX_AGE = 7 * 24 * 60 * 60 * 1000; // 7 days in milliseconds
    
    caches.open(CACHE_NAME).then(cache => {
        cache.keys().then(keys => {
            keys.forEach(request => {
                cache.match(request).then(response => {
                    if (response) {
                        const cachedDate = response.headers.get('date');
                        if (cachedDate) {
                            const age = Date.now() - new Date(cachedDate).getTime();
                            if (age > MAX_AGE) {
                                cache.delete(request);
                            }
                        }
                    }
                });
            });
        });
    });
}

// Run cleanup every hour
setInterval(cleanupOldData, 60 * 60 * 1000);

/**
 * Network status monitoring
 */
self.addEventListener('online', () => {
    // Trigger background sync when connection is restored
    self.registration.sync.register('background-message-sync');
});

self.addEventListener('offline', () => {
    // Connection lost
});