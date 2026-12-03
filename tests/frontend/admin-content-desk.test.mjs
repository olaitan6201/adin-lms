import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

const src = fileURLToPath(new URL('../../resources/js/', import.meta.url));
let server;

before(async () => {
    server = await createServer({
        configFile: false,
        appType: 'custom',
        resolve: { alias: { '@': src }, dedupe: ['react', 'react-dom'] },
        server: { middlewareMode: true, hmr: false, ws: false, watch: null },
    });
});

after(() => server?.close());

function module(overrides = {}) {
    return {
        id: 'module-1',
        order: 1,
        title: 'Getting started',
        kind: 'Reading',
        objectives: 'Read the introduction.',
        items: 2,
        completion: 40,
        state: 'published',
        published: true,
        opensAt: null,
        closesAt: null,
        update: 'Add lesson',
        materials: '2 items',
        ...overrides,
    };
}

test('the weekly module table keeps the prototype column labels', async () => {
    const table = await server.ssrLoadModule('/resources/js/components/registry/content/ModuleTable.tsx');
    const html = renderToStaticMarkup(
        createElement(table.ModuleTable, {
            reference: 'ACC302',
            modules: [module()],
            onAdd: () => {},
            onEdit: () => {},
            onUpload: () => {},
            onManuscript: () => {},
            onViewResources: () => {},
        }),
    );

    assert.match(html, /<th scope="col">Module<\/th>/, 'the prototype names the weekly unit column');
    assert.match(html, /<th scope="col">Learner progress<\/th>/, 'the prototype names the completion column');
    assert.match(html, />40%</, 'the completion column still renders the learner percentage');
});
