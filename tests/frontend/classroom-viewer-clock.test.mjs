import assert from 'node:assert/strict';
import { after, test } from 'node:test';
import { fileURLToPath } from 'node:url';
import { createElement } from 'react';
import { renderToStaticMarkup } from 'react-dom/server';
import { createServer } from 'vite';

const src = fileURLToPath(new URL('../../resources/js/', import.meta.url));
const servers = new Map();

const session = {
    id: 'class-1',
    title: 'Week 3 seminar',
    course: 'CSC101',
    starts: '14 Mar 2027, 06:30',
    startsAt: '2027-03-14T06:30:00+00:00',
    duration: '90 min',
    mode: 'Conferencing link',
    attendees: 0,
    capacity: 40,
    state: 'scheduled',
};

/**
 * The desk, rendered as a browser in `zone` would render it.
 *
 * `LearnerTime` builds its formatter when the module is first evaluated, so each zone needs its own module
 * graph rather than a timezone change after the fact.
 */
async function deskIn(zone, overrides = {}) {
    process.env.TZ = zone;
    if (!servers.has(zone)) {
        servers.set(zone, await createServer({
            configFile: false,
            appType: 'custom',
            resolve: { alias: { '@': src }, dedupe: ['react', 'react-dom'] },
            server: { middlewareMode: true, hmr: false, ws: false, watch: null },
        }));
    }
    const { SessionTable } = await servers.get(zone).ssrLoadModule('/resources/js/components/learning/SessionTable.tsx');

    return renderToStaticMarkup(createElement(SessionTable, {
        liveClasses: [{ ...session, ...overrides }],
        openDetails: () => {},
        openSchedule: () => {},
    }));
}

/** The text of the start cell's <time> element, which is the only place the row shows a clock. */
function shown(html) {
    const match = /<time[^>]*>([^<]*)<\/time>/.exec(html);
    assert.ok(match, `The desk rendered no local time: ${html.slice(0, 400)}`);

    return match[1];
}

test('one session is shown at two different local times to two viewers', async () => {
    const newYork = shown(await deskIn('America/New_York'));
    const london = shown(await deskIn('Europe/London'));

    assert.equal(newYork, 'Mar 14, 2027, 1:30 AM');
    assert.equal(london, 'Mar 14, 2027, 6:30 AM');
    assert.notEqual(newYork, london);
});

test('the same instant is carried to the reader so their own clock change is honoured', async () => {
    const html = await deskIn('America/New_York');
    const carried = /<time dateTime="([^"]+)"/.exec(html)[1];

    assert.equal(carried, '2027-03-14T06:30:00+00:00');
    assert.equal(new Date(carried).getTime(), Date.UTC(2027, 2, 14, 6, 30));
    assert.doesNotMatch(html, /14 Mar 2027, 06:30/, 'The desk still shows the institution clock as the row time.');
});

test('a moved session changes what each viewer is shown', async () => {
    const before = shown(await deskIn('America/New_York', { startsAt: '2026-12-01T09:00:00+00:00' }));
    const after = shown(await deskIn('America/New_York'));

    assert.equal(before, 'Dec 1, 2026, 4:00 AM');
    assert.equal(after, 'Mar 14, 2027, 1:30 AM');
});

after(async () => {
    for (const server of servers.values()) {
        await server.close();
    }
});
