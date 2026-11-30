import assert from 'node:assert/strict';
import { after, before, test } from 'node:test';
import { readFileSync } from 'node:fs';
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

function finding(overrides) {
    return {
        id: 'finding-1',
        title: 'Outcome has no assessment',
        course: 'CSC101',
        owner: 'Dr. Amaka Eze',
        age: '3 days',
        state: 'open',
        label: 'Open',
        tone: 'amber',
        severity: 'high',
        dot: 'bg-rose-500',
        decision: 'Acknowledge',
        href: '/admin/qa/findings/finding-1/decision',
        ...overrides,
    };
}

test('the findings table reaches the decision the desk publishes', async () => {
    const panel = await server.ssrLoadModule('/resources/js/components/academics/quality/FindingsPanel.tsx');
    const html = renderToStaticMarkup(
        createElement(panel.FindingsPanel, {
            findings: [
                finding({}),
                finding({
                    id: 'finding-2',
                    state: 'resolved',
                    label: 'Resolved',
                    tone: 'emerald',
                    decision: null,
                    href: null,
                }),
            ],
        }),
    );

    assert.match(html, />Acknowledge</, 'the published decision label must reach the reviewer');
    assert.match(html, /No decision pending/);
    assert.equal(
        [...html.matchAll(/<button/g)].length,
        1,
        'a closed finding must not offer a decision control',
    );
});

test('the decision control submits the field the request validates', () => {
    const code = readFileSync(
        `${src}components/academics/quality/FindingDecision.tsx`,
        'utf8',
    );

    assert.match(code, /name="reason"/, 'DecideQualityFindingRequest requires a trimmed reason');
    assert.match(code, /form\.post\(finding\.href/, 'the control must post to the endpoint the desk published');
});
