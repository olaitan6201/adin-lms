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
        resolve: { alias: { '@': src } },
        optimizeDeps: { noDiscovery: true },
        server: { middlewareMode: true, ws: false, watch: null },
    });
});
after(() => server?.close());

async function render(module, name, props) {
    const components = await server.ssrLoadModule(`/resources/js/components/${module}.tsx`);
    return renderToStaticMarkup(createElement(components[name], props));
}

function attribute(tag, name) {
    const match = tag.match(new RegExp(`\\s${name}="([^"]*)"`));
    assert.ok(match, `Expected ${name} on ${tag}`);
    return match[1];
}

test('ordinary crest URLs remain decorative images, including URLs with a fragment', async () => {
    for (const src of ['/brand/adin/crest.svg', '/other.svg#crest-art']) {
        const html = await render('icons/InstitutionMark', 'InstitutionMark', { source: { kind: 'image', src } });
        const image = html.match(/<img\b[^>]*>/)?.[0];
        assert.ok(image, `Expected an image for ${src}`);
        assert.equal(attribute(image, 'src'), src);
        assert.equal(attribute(image, 'alt'), '');
        assert.doesNotMatch(html, /<use\b/);
    }
});

