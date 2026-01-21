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
    console.log('Service Worker: Installing...');
    
    event.waitUntil(
        caches.open(CACHE_NAME)
            .then((cache) => {
                console.log('Service Worker: Caching static assets');
                return cache.addAll(STATIC_CACHE_ASSETS);
            })
            .then(() => {
                console.log('Service Worker: Installation complete');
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
    console.log('Service Worker: Activating...');
    
    event.waitUntil(
        Promise.all([
            // Clean up old caches
            caches.keys().then((cacheNames) => {
                return Promise.all(
                    cacheNames
                        .filter((cacheName) => cacheName !== CACHE_NAME)
                        .map((cacheName) => {
                            console.log('Service Worker: Deleting old cache', cacheName);
                            return caches.delete(cacheName);
                        })
                );
            }),
            // Take control of all clients
            self.clients.claim()
        ]).then(() => {
            console.log('Service Worker: Activation complete');
        })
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
        console.log('Service Worker: Network failed, trying cache', error);
        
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
        console.error('Service Worker: Cache-first failed', error);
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
        console.log('Service Worker: Network update failed', error);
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
        console.log('Service Worker: Background sync triggered');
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
            console.log('Service Worker: No pending messages to sync');
            return;
        }
        
        console.log(`Service Worker: Syncing ${pendingMessages.length} pending messages`);
        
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
                    console.log('Service Worker: Message synced successfully', message.id);
                } else {
                    console.error('Service Worker: Failed to sync message', message.id, response.status);
                }
            } catch (error) {
                console.error('Service Worker: Error syncing message', message.id, error);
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
    console.log('Service Worker: Push notification received');
    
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
            console.error('Service Worker: Error parsing push data', error);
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
    console.log('Service Worker: Notification clicked', event.action);
    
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
        console.error('Service Worker: Error getting pending messages', error);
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
        console.error('Service Worker: Error removing pending message', error);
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
            console.log('Service Worker: Unknown message type', type);
    }
});

/**
 * Cache specific URLs
 */
async function cacheUrls(urls) {
    try {
        const cache = await caches.open(CACHE_NAME);
        await cache.addAll(urls);
        console.log('Service Worker: URLs cached successfully', urls);
    } catch (error) {
        console.error('Service Worker: Error caching URLs', error);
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
        console.log('Service Worker: All caches cleared');
    } catch (error) {
        console.error('Service Worker: Error clearing caches', error);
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
                                console.log('Service Worker: Deleted old cached response', request.url);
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
    console.log('Service Worker: Connection restored');
    // Trigger background sync when connection is restored
    self.registration.sync.register('background-message-sync');
});

self.addEventListener('offline', () => {
    console.log('Service Worker: Connection lost');
});

console.log('Service Worker: Script loaded successfully');