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

// Literal props only: the desk must not reach for a substitute record when it has nothing to show.
const empty = {
    session: {
        id: 'session-1',
        course: 'CSC101',
        title: 'Live class',
        date: '1 January 2026',
        time: '09:00',
        method: 'In person',
        state: 'scheduled',
        present: 0,
        absent: 0,
        excused: 0,
    },
    learners: [],
    bands: [],
    sessionCount: 0,
};

test('the attendance desk shows its empty history instead of a sample class', async () => {
    const { default: AttendanceDesk } = await server.ssrLoadModule('/resources/js/components/assessments/AttendanceDesk.tsx');
    const html = renderToStaticMarkup(createElement(AttendanceDesk, empty));
    assert.match(html, /No records to display/);
    assert.doesNotMatch(html, /<dialog\b/);
    assert.match(html, /No attendance distribution available\./);
    assert.doesNotMatch(html, /(?:NaN|Infinity|undefined)/);
});

test('the attendance desk scopes itself to the class it was opened for', async () => {
    const { default: AttendanceDesk } = await server.ssrLoadModule('/resources/js/components/assessments/AttendanceDesk.tsx');
    const html = renderToStaticMarkup(createElement(AttendanceDesk, empty));
    assert.match(html, /Live class/);
    assert.match(html, /CSC101/);
    assert.doesNotMatch(html, /Open register/);
    assert.doesNotMatch(html, /<dialog\b/);
});
