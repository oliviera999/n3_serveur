/**
 * Service Worker pour PWA n³ IoT
 * Gère le cache offline et les notifications push
 */

const CACHE_NAME = 'n3-iot-v6.73.0';
// Cache runtime versionné (aligné sur CACHE_NAME) : les anciens caches runtime
// non versionnés / d'anciennes versions sont purgés à l'activation.
const RUNTIME_CACHE = 'n3-iot-runtime-v6.73.0';
// Borne la croissance du cache runtime (éviction FIFO à l'ajout).
const RUNTIME_MAX_ENTRIES = 60;

/**
 * Limite le nombre d'entrées d'un cache (éviction FIFO : caches.keys() renvoie
 * les requêtes dans l'ordre d'insertion, on supprime donc les plus anciennes).
 */
async function trimCache(cacheName, maxEntries) {
    const cache = await caches.open(cacheName);
    const keys = await cache.keys();
    if (keys.length <= maxEntries) {
        return;
    }
    for (let i = 0; i < keys.length - maxEntries; i++) {
        await cache.delete(keys[i]);
    }
}

// Assets à mettre en cache lors de l'installation. Aucune page HTML : une page de supervision
// ressortie du cache montre un état ancien comme s'il était actuel (incident du 26/12/2026).
const STATIC_ASSETS = [
    '/assets/css/main.css',
    '/assets/css/theme-variables.css',
    '/assets/css/realtime-styles.css',
    '/assets/css/fontawesome.min.css',
    '/assets/webfonts/fa-solid-900.woff2',
    '/assets/js/jquery.min.js',
    '/assets/js/main.js',
    '/assets/js/toast-notifications.js',
    '/assets/js/realtime-updater.js',
    '/assets/js/pwa-init.js',
    '/manifest.json',
];

// Page servie quand le serveur est injoignable (lien href="" = même adresse, sans script).
const OFFLINE_HTML = `<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Serveur injoignable | n³ IoT</title>
<style>
body { margin: 0; min-height: 100vh; display: flex; align-items: center; justify-content: center;
    background: #008B74; color: #212931; font: 1rem/1.6 system-ui, sans-serif; }
main { max-width: 26rem; margin: 1rem; padding: 2rem; border-radius: 12px; background: #fff; text-align: center; }
h1 { margin: 0 0 1rem; font-size: 1.4rem; }
a { display: inline-block; margin-top: 1rem; padding: .8rem 1.6rem; border-radius: 8px;
    background: #007561; color: #fff; text-decoration: none; }
</style>
</head>
<body>
<main>
<h1>Serveur injoignable</h1>
<p>Cet appareil n'arrive pas à joindre le site n³ IoT. Vérifiez la connexion, ou essayez un autre réseau (Wi-Fi ou données mobiles).</p>
<a href="">Réessayer</a>
</main>
</body>
</html>`;

function offlineResponse() {
    return new Response(OFFLINE_HTML, {
        status: 503,
        headers: { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' }
    });
}

// URLs d'API à ne jamais cacher (toujours réseau)
const API_URLS = [
    '/api/realtime/',
    '/api/outputs/',
    '/post-data',
    '/heartbeat',
];

// OAuth / MCP : ne jamais intercepter (consentement, jetons, discovery).
const BYPASS_PATH_PREFIXES = [
    '/oauth/',
    '/mcp',
    '/.well-known/oauth-',
];

/**
 * Installation du Service Worker
 */
self.addEventListener('install', event => {
    console.log('[SW] Installing...');

    event.waitUntil(
        caches.open(CACHE_NAME)
            .then(cache => {
                console.log('[SW] Caching static assets');
                return cache.addAll(STATIC_ASSETS);
            })
            .catch(err => {
                console.error('[SW] Failed to cache assets:', err);
            })
    );

    self.skipWaiting();
});

/**
 * Activation du Service Worker
 */
self.addEventListener('activate', event => {
    console.log('[SW] Activating...');

    event.waitUntil(
        caches.keys().then(cacheNames => {
            return Promise.all(
                cacheNames
                    .filter(name => name !== CACHE_NAME && name !== RUNTIME_CACHE)
                    .map(name => {
                        console.log('[SW] Deleting old cache:', name);
                        return caches.delete(name);
                    })
            );
        })
    );

    return self.clients.claim();
});

/**
 * Interception des requêtes réseau
 * Assets : réseau d'abord, cache en repli. Pages : réseau, sinon page « Serveur injoignable ».
 */
self.addEventListener('fetch', event => {
    const { request } = event;
    const url = new URL(request.url);

    // Laisser le navigateur gérer OAuth/MCP sans SW (évite CSP / erreurs réseau sur /oauth/authorize).
    if (BYPASS_PATH_PREFIXES.some(prefix => url.pathname === prefix || url.pathname.startsWith(prefix))) {
        return;
    }

    // Autres domaines (Google Fonts, CDN) : la CSP du worker (connect-src 'self') refuserait le fetch.
    if (url.origin !== self.location.origin) {
        return;
    }

    if (API_URLS.some(apiUrl => url.pathname.includes(apiUrl))) {
        event.respondWith(fetch(request));
        return;
    }

    if (request.method !== 'GET') {
        event.respondWith(fetch(request));
        return;
    }

    // Navigation HTML : détectée via request.mode ou l'en-tête Accept.
    // Jamais mise en cache ni ressortie du cache.
    const isHtmlNav = request.mode === 'navigate'
        || (request.headers.get('accept') || '').includes('text/html');

    event.respondWith(
        fetch(request)
            .then(response => {
                // Assets statiques uniquement : GET 200, jamais le HTML de navigation.
                if (response.status === 200 && !isHtmlNav) {
                    const responseClone = response.clone();
                    caches.open(RUNTIME_CACHE).then(cache => {
                        cache.put(request, responseClone);
                        trimCache(RUNTIME_CACHE, RUNTIME_MAX_ENTRIES);
                    });
                }

                return response;
            })
            .catch(() => {
                if (isHtmlNav) {
                    return offlineResponse();
                }

                // Préchargés sans ?v=… : version exacte d'abord, sinon même fichier sans tenir compte de la version.
                return caches.match(request)
                    .then(exact => exact || caches.match(request, { ignoreSearch: true }))
                    .then(cachedResponse => {
                        if (cachedResponse) {
                            console.log('[SW] Serving from cache:', request.url);
                            return cachedResponse;
                        }

                        return Response.error();
                    });
            })
    );
});

/**
 * Gestion des notifications push
 */
self.addEventListener('push', event => {
    console.log('[SW] Push notification received');

    let data = {};
    if (event.data) {
        data = event.data.json();
    }

    const title = data.title || 'n³ IoT Aquaponie';
    const options = {
        body: data.body || 'Nouvelle notification',
        icon: '/assets/icons/icon-192.png',
        badge: '/assets/icons/icon-72.png',
        vibrate: [200, 100, 200],
        tag: data.tag || 'general',
        requireInteraction: data.requireInteraction || false,
        data: {
            url: data.url || '/aquaponie',
            timestamp: Date.now()
        },
        actions: data.actions || [
            { action: 'open', title: 'Ouvrir' },
            { action: 'close', title: 'Fermer' }
        ]
    };

    event.waitUntil(
        self.registration.showNotification(title, options)
    );
});

/**
 * Click sur notification
 */
self.addEventListener('notificationclick', event => {
    console.log('[SW] Notification clicked:', event.action);

    event.notification.close();

    if (event.action === 'close') {
        return;
    }

    const urlToOpen = event.notification.data.url || '/aquaponie';

    event.waitUntil(
        clients.matchAll({ type: 'window', includeUncontrolled: true })
            .then(windowClients => {
                for (const client of windowClients) {
                    if (client.url.includes(urlToOpen) && 'focus' in client) {
                        return client.focus();
                    }
                }

                if (clients.openWindow) {
                    return clients.openWindow(urlToOpen);
                }
            })
    );
});

/**
 * Synchronisation en arrière-plan (quand connexion revient)
 */
self.addEventListener('sync', event => {
    console.log('[SW] Background sync:', event.tag);

    if (event.tag === 'sync-data') {
        event.waitUntil(syncDataWithServer());
    }
});

async function syncDataWithServer() {
    try {
        console.log('[SW] Syncing data with server...');

        const response = await fetch('/api/realtime/sensors/latest');

        if (response.ok) {
            const data = await response.json();
            console.log('[SW] Sync successful:', data);

            const clients = await self.clients.matchAll();
            clients.forEach(client => {
                client.postMessage({
                    type: 'SYNC_COMPLETE',
                    data: data
                });
            });
        }
    } catch (error) {
        console.error('[SW] Sync failed:', error);
    }
}

/**
 * Messages depuis l'application
 */
self.addEventListener('message', event => {
    console.log('[SW] Message received:', event.data);

    if (event.data.type === 'SKIP_WAITING') {
        self.skipWaiting();
    }

    if (event.data.type === 'CACHE_URLS') {
        event.waitUntil(
            caches.open(RUNTIME_CACHE)
                .then(cache => cache.addAll(event.data.urls))
        );
    }

    if (event.data.type === 'CLEAR_CACHE') {
        event.waitUntil(
            caches.keys().then(names => Promise.all(names.map(name => caches.delete(name))))
        );
    }
});
