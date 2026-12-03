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

async function verification(props) {
    const { SessionVerification } = await server.ssrLoadModule(
        '/resources/js/components/assessments/attendance/SessionVerification.tsx',
    );

    return renderToStaticMarkup(createElement(SessionVerification, props));
}

// A register opens without a code now, so the panel must read as un-issued instead of as a blank secret.
test('the verification panel issues a code a live class does not have yet', async () => {
    const missing = await verification({ course: 'CSC101', code: null, persisted: true });
    assert.match(missing, /No session code issued yet/);
    assert.match(missing, /Issue code/);
    assert.doesNotMatch(missing, /Refresh code/);
    assert.doesNotMatch(missing, /undefined|NaN|null/);

    const shown = await verification({ course: 'CSC101', code: 'CSC101-AB12CD', persisted: true });
    assert.match(shown, /<output>CSC101-AB12CD<\/output>/);
    assert.match(shown, /Refresh code/);
    assert.doesNotMatch(shown, /No session code issued yet/);
});
