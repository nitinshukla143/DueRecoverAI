const cacheName = 'duerecover-offline-v1';
const assets = ['/offline.html', '/offline.js', '/icon-192.png', '/icon-512.png'];
self.addEventListener('install', event => {
    event.waitUntil(caches.open(cacheName).then(cache => cache.addAll(assets)));
});
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const key of await caches.keys()) {
            if (key.startsWith('duerecover-offline-') && key !== cacheName) await caches.delete(key);
        }
        await self.clients.claim();
    })());
});
self.addEventListener('fetch', event => {
    const url = new URL(event.request.url);
    if (event.request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (assets.includes(url.pathname) && !url.search) {
        event.respondWith(caches.open(cacheName).then(async cache => await cache.match(url.pathname) || fetch(event.request)));
    } else if (event.request.mode === 'navigate' && ['/dashboard', '/invoices', '/invoices/create', '/my-invoices'].includes(url.pathname)) {
        event.respondWith(fetch(event.request).catch(async () => {
            const cache = await caches.open(cacheName);
            return await cache.match('/offline.html') || Response.error();
        }));
    }
});
self.addEventListener('notificationclick', event => {
    event.notification.close();
    event.waitUntil(self.clients.openWindow('/dashboard'));
});
self.addEventListener('push', event => {
    const flags = event.data?.json() ?? {};
    const body = [flags.paid && 'A payment was recorded.', flags.late && 'More invoices are overdue.'].filter(Boolean).join(' ');
    event.waitUntil(self.registration.showNotification('DueRecover AI', {
        body: body || 'Review your dashboard.', tag: 'due-activity', icon: '/icon-192.png',
    }));
});
