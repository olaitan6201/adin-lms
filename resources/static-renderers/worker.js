const htmlHeaders = { 'Content-Type': 'text/html; charset=utf-8', 'Cache-Control': 'no-store' };
const savedMaterials = 'adin-saved-materials';
const owners = new Map();
const materialFile = /^\/courses\/[^/]+\/learning\/files\/[^/]+$/;
// Let the browser preserve Range headers when streaming a recording.
const streamFile = /^\/courses\/[^/]+\/learning\/files\/[^/]+\/stream$/;

self.addEventListener('install', () => self.skipWaiting());
self.addEventListener('activate', event => {
    event.waitUntil((async () => {
        for (const name of await caches.keys()) {
            if (name.startsWith('adin-public-fixtures:')) {
                await caches.delete(name);
            }
        }
        await self.clients.claim();
    })());
});

function clearIdentity(except) {
    owners.clear();
    return self.clients.matchAll().then(clients => {
        for (const client of clients) {
            if (client.id !== except) {
                client.postMessage({ type: 'adin:identity-cleared' });
            }
        }
    });
}

self.addEventListener('message', event => {
    if (event.data?.type !== 'adin:identity' || !event.source?.id) {
        return;
    }
    if (new URL(event.source.url).origin !== self.location.origin) {
        return;
    }
    const owner = event.data.owner;
    if (owner === null) {
        event.waitUntil(clearIdentity());
        return;
    }
    if (typeof owner !== 'string' || owner === '') {
        return;
    }
    if ([...owners.values()].some(current => current !== owner)) {
        event.waitUntil(clearIdentity(event.source.id));
    }
    owners.set(event.source.id, owner);
});

async function materialResponse(event) {
    let response;
    try {
        response = await fetch(event.request, { cache: 'no-store' });
    } catch (error) {
        const owner = owners.get(event.clientId);
        if (owner) {
            const cache = await caches.open(`${savedMaterials}:${owner}`);
            const saved = await cache.match(event.request, { ignoreVary: true });
            if (saved && owners.get(event.clientId) === owner) {
                return saved;
            }
        }
        throw error;
    }
    if (response.redirected || [401, 403, 404].includes(response.status)) {
        await clearIdentity();
    }
    return response;
}

self.addEventListener('fetch', event => {
    const request = event.request;
    const url = new URL(request.url);
    if (url.origin !== self.location.origin || url.username || url.password) {
        return;
    }
    if (request.method === 'POST' && url.pathname === '/logout') {
        event.waitUntil(clearIdentity());
    }
    if (request.method !== 'GET' || streamFile.test(url.pathname)) {
        return;
    }
    if (materialFile.test(url.pathname)) {
        event.respondWith(materialResponse(event));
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
