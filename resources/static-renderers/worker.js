const htmlHeaders = { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' };

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('adin-public-fixtures:')) await caches.delete(name);
        }
        await self.clients.claim();
    })());
});

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.username || url.password) return;
    const navigation = request.mode === 'navigate';
    if (navigation || request.headers.get('X-Inertia') === 'true') {
        event.respondWith(fetch(request, { cache: 'no-store' }).catch(() =>
            new Response(OFFLINE_DOCUMENT, { status: 503, headers: htmlHeaders })));
    } else {
        event.respondWith(fetch(request, { cache: 'no-store' }));
    }
});
