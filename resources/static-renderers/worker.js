const htmlHeaders = { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' };
// The cache the downloads screen writes. Nothing here ever stores a copy: only the learner's save does.
const savedMaterials = 'adin-saved-materials';
// One authorised material file, `/courses/{offering}/learning/files/{version}`. Preview and caption
// requests carry a query string, so they never match a saved copy and keep the live behaviour.
const materialFile = /^\/courses\/[^/]+\/learning\/files\/[^/]+$/;

// Without this the learner keeps the previous worker, and its older save rules, until every tab closes.
self.addEventListener('install', () => self.skipWaiting());

self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('adin-public-fixtures:')) await caches.delete(name);
        }
        await self.clients.claim();
    })());
});

/**
 * A saved copy answers before the network does, because it is the material as it was when the learner
 * saved it. With no saved copy the request goes to the server exactly as it did before.
 */
async function savedFirst(request) {
    const cache = await caches.open(savedMaterials);
    const saved = await cache.match(request, { ignoreVary: true });

    return saved ?? fetch(request, { cache: 'no-store' });
}

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (request.method !== 'GET' || url.origin !== self.location.origin) return;
    if (url.username || url.password) return;
    if (materialFile.test(url.pathname)) {
        event.respondWith(savedFirst(request));
        return;
    }
    const navigation = request.mode === 'navigate';
    if (navigation || request.headers.get('X-Inertia') === 'true') {
        event.respondWith(fetch(request, { cache: 'no-store' }).catch(() =>
            new Response(OFFLINE_DOCUMENT, { status: 503, headers: htmlHeaders })));
    } else {
        event.respondWith(fetch(request, { cache: 'no-store' }));
    }
});
