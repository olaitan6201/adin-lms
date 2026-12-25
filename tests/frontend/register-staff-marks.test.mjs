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
        optimizeDeps: { noDiscovery: true },
        server: { middlewareMode: true, ws: false, watch: null },
    });
});

after(() => server?.close());

const session = {
    id: 'session-1',
    course: 'CSC101',
    title: 'Week 5 seminar',
    date: '5 March 2026',
    time: '09:00 - 10:00',
    method: 'Manual',
    state: 'open',
    present: 1,
    absent: 0,
    excused: 0,
};
const learners = [{ value: 'learner-1', name: 'Ada Demo', matric: 'DEMO/26/ADA', mark: 'present' }];
const staff = [{ value: 'lecturer-1', name: 'Demo Lecturer', matric: 'DEMO-L1', mark: '' }];

test('the register edits a staff mark without letting All present claim it', async () => {
    const marks = await server.ssrLoadModule(
        '/resources/js/components/assessments/attendance/registerMarks.ts',
    );
    const initial = marks.initialMarks(session, marks.registerRoster({ participants: learners, staff }));

    assert.deepEqual(Object.keys(initial).sort(), ['learner-1', 'lecturer-1']);

    const swept = marks.presentLearners({ ...initial, 'lecturer-1': 'absent' }, ['learner-1']);

    assert.equal(swept['learner-1'], 'present');
    assert.equal(swept['lecturer-1'], 'absent', 'All present rewrote a staff mark.');

    const changes = marks.markChanges(initial, { ...initial, 'lecturer-1': 'present' }, {});

    assert.deepEqual(changes, [{ user_id: 'lecturer-1', status: 'present', reason: null }]);
});

test('the classroom register shows teaching staff in their own section', async () => {
    const { RegisterEditor } = await server.ssrLoadModule(
        '/resources/js/components/assessments/attendance/RegisterEditor.tsx',
    );
    const html = renderToStaticMarkup(createElement(RegisterEditor, {
        session,
        learners,
        staff,
        initial: { 'learner-1': 'present', 'lecturer-1': '' },
        close: () => {},
        save: () => {},
    }));

    assert.match(html, /1 editable learners/);
    assert.match(html, /Teaching staff/);
    assert.match(html, /1 allocated to this offering/);
    assert.match(html, /Demo Lecturer/);
});

test('a register with no allocated staff keeps the section off the screen', async () => {
    const { RegisterEditor } = await server.ssrLoadModule(
        '/resources/js/components/assessments/attendance/RegisterEditor.tsx',
    );
    const html = renderToStaticMarkup(createElement(RegisterEditor, {
        session,
        learners,
        staff: [],
        initial: { 'learner-1': 'present' },
        close: () => {},
        save: () => {},
    }));

    assert.doesNotMatch(html, /Teaching staff/);
    assert.doesNotMatch(html, /(?:NaN|undefined)/);
});
