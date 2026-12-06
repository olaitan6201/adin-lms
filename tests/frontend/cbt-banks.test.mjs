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
        server: { middlewareMode: true, hmr: false, ws: false, watch: null },
    });
});
after(() => server?.close());

const desk = {
    banks: [
        {
            id: '01972f10-a1c4-7cb1-87e3-d93bc092a2c1',
            topic: 'Objective bank',
            course: 'DEMO-CSC101',
            courseTitle: 'Introduction to Computing',
            questions: 0,
            types: '',
            access: 'restricted',
            sittings: 0,
            detail: '/admin/cbt/banks/01972f10-a1c4-7cb1-87e3-d93bc092a2c1',
        },
        {
            id: '01972f10-a1c4-7cb1-87e3-d93bc092a2c2',
            topic: 'Comprehension prompts',
            course: 'DEMO-CSC102',
            courseTitle: 'Programming Fundamentals',
            questions: 0,
            types: '',
            access: 'open',
            sittings: 0,
            detail: '/admin/cbt/banks/01972f10-a1c4-7cb1-87e3-d93bc092a2c2',
        },
    ],
    exams: [],
    log: [],
    counts: { banks: 2, exams: 0, accommodations: 0 },
    capabilities: { author: true },
    defaults: { durationSeconds: 3600, maxAttempts: 1, opensAt: '', closesAt: '' },
    routes: {
        page: '/admin/cbt',
        courses: '/admin/cbt/courses',
        items: '/admin/cbt/items',
        blueprint: '/admin/cbt/blueprint',
        questions: '/admin/cbt/questions',
        examinations: '/admin/cbt/examinations',
    },
};

async function renderDesk(banks) {
    const { default: AdminCbt } = await server.ssrLoadModule('/resources/js/pages/Admin/Cbt.tsx');

    return renderToStaticMarkup(createElement(AdminCbt, { ...desk, banks }));
}

test('the question-bank table carries the prototype access column between Types and the action', async () => {
    const html = await renderDesk(desk.banks);
    const headers = [...html.matchAll(/<th\b[^>]*>(.*?)<\/th>/g)].map((match) => match[1]);

    assert.deepEqual(headers, ['Bank', 'Items', 'Types', 'Access', '']);
    assert.match(html, /Restricted to officers/);
    assert.match(html, /Open to lecturer/);
});

test('every bank state has one badge, so an open bank is never labelled restricted', async () => {
    const html = await renderDesk(desk.banks.map((bank) => ({ ...bank, access: 'open' })));

    assert.equal([...html.matchAll(/Open to lecturer/g)].length, 2);
    assert.doesNotMatch(html, /Restricted to officers/);
});
