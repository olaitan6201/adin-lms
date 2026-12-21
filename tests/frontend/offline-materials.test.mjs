import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import vm from 'node:vm';

const url = 'https://portal.test/courses/course/learning/files/version';

function worker() {
    const handlers = new Map();
    const reads = [];
    let network = async () => { throw new TypeError('Offline'); };
    const context = {
        URL, Request, Response, Map, OFFLINE_DOCUMENT: 'Offline',
        fetch: (...args) => network(...args),
        caches: {
            open: async (name) => ({ match: async () => {
                reads.push(name);
                return new Response(name.endsWith(':alice') ? 'Alice private copy' : 'Other private copy');
            } }),
        },
        self: {
            location: { origin: 'https://portal.test' },
            clients: { matchAll: async () => [] },
            addEventListener: (name, handler) => handlers.set(name, handler),
        },
    };
    vm.runInNewContext(readFileSync('resources/static-renderers/worker.js', 'utf8'), context);
    return {
        reads,
        online: (response) => { network = async () => response; },
        offline: () => { network = async () => { throw new TypeError('Offline'); }; },
        identity: (client, owner) => handlers.get('message')?.({
            source: { id: client, url: 'https://portal.test/student/downloads' },
            data: { type: 'adin:identity', owner }, waitUntil: () => {},
        }),
        request: async (client, request = new Request(url)) => {
            let response;
            handlers.get('fetch')({ request, clientId: client, waitUntil: () => {}, respondWith: (promise) => { response = promise; } });
            return response;
        },
    };
}

test('offline copies are read only from the authenticated client owner namespace', async () => {
    const app = worker();
    app.identity('tab-a', 'alice');
    assert.equal(await (await app.request('tab-a')).text(), 'Alice private copy');
    assert.deepEqual(app.reads, ['adin-saved-materials:alice']);
    app.identity('tab-b', 'bob');
    await assert.rejects(() => app.request('tab-a'), /Offline/);
    assert.equal(await (await app.request('tab-b')).text(), 'Other private copy');
    assert.deepEqual(app.reads, ['adin-saved-materials:alice', 'adin-saved-materials:bob']);
});

test('unauthenticated clients never open saved copies or the unowned legacy cache', async () => {
    const app = worker();
    await assert.rejects(() => app.request('unknown'), /Offline/);
    assert.deepEqual(app.reads, []);
});

test('online authorization refusals never fall back to cached private bytes', async () => {
    const app = worker();
    for (const status of [401, 403, 404]) {
        app.identity('tab-a', 'alice');
        app.online(new Response('Access refused', { status }));
        assert.equal((await app.request('tab-a')).status, status);
        app.offline();
        await assert.rejects(() => app.request('tab-a'), /Offline/);
    }
    assert.deepEqual(app.reads, []);
});

test('a login redirect after session expiry revokes the retained-copy binding', async () => {
    const app = worker();
    app.identity('tab-a', 'alice');
    app.online({ status: 200, redirected: true });
    assert.equal((await app.request('tab-a')).redirected, true);
    app.offline();
    await assert.rejects(() => app.request('tab-a'), /Offline/);
    assert.deepEqual(app.reads, []);
});

test('sign-out clears all client bindings without deleting retained copies', async () => {
    const app = worker();
    app.identity('tab-a', 'alice');
    app.identity('tab-b', 'alice');
    await app.request('tab-a', new Request('https://portal.test/logout', { method: 'POST' }));
    await assert.rejects(() => app.request('tab-b'), /Offline/);
    assert.deepEqual(app.reads, []);
});
