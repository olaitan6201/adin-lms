const htmlHeaders = { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' };
// The cache the downloads screen writes. Nothing here ever stores a copy: only the learner's save does.
const savedMaterials = 'adin-saved-materials';
// One authorised material file, `/courses/{offering}/learning/files/{version}`. A preview request carries a
// query string, so it never matches a saved copy and keeps the live behaviour. A caption track is not here at
// all: it streams from the player's own door below, never from this one.
const materialFile = /^\/courses\/[^/]+\/learning\/files\/[^/]+$/;
// The player's span read of a recording. A range request handed to a worker arrives as a plain GET, so a
// re-fetch here loses the span and carries the whole recording; leaving it unhandled lets the browser's own
// Range header reach the server, which is what makes seeking cheap. Nothing here stores a recording anyway.
const streamFile = /^\/courses\/[^/]+\/learning\/files\/[^/]+\/stream$/;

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
    if (streamFile.test(url.pathname)) return;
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
