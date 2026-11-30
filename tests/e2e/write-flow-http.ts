import { type Page } from '@playwright/test';
import { appendFileSync, mkdirSync, writeFileSync } from 'node:fs';

export type Probe = {
    flow: string;
    method: 'GET' | 'POST' | 'PUT' | 'PATCH' | 'DELETE';
    path: string;
    form?: Record<string, number | string>;
    label: string;
    expect: number[];
};

export type Outcome = { status: number; body: string };

export type Upload = { name: string; mimeType: string; buffer: Buffer };

const evidenceDir = `${process.cwd()}/.agent-work`;

mkdirSync(evidenceDir, { recursive: true });

const evidenceLog = `${evidenceDir}/write-flow-evidence.log`;

if (process.env.WRITE_FLOW_KEEP_EVIDENCE !== '1') {
    writeFileSync(evidenceLog, '');
}

/** Appends one reproducible evidence line; every claim in the findings file points back to this log. */
export function record(line: string) {
    appendFileSync(evidenceLog, `${line}\n`);
    console.log(line);
}

async function csrfHeaders(page: Page): Promise<Record<string, string>> {
    const cookies = await page.context().cookies();
    const xsrf = cookies.find((cookie) => cookie.name === 'XSRF-TOKEN');

    return {
        Accept: 'application/json',
        ...(xsrf ? { 'X-XSRF-TOKEN': decodeURIComponent(xsrf.value) } : {}),
    };
}

/** Sends a write as the signed-in context and returns the raw first response without following redirects. */
export async function send(page: Page, probe: Probe): Promise<Outcome> {
    const response = await page.request.fetch(probe.path, {
        method: probe.method,
        headers: await csrfHeaders(page),
        form: probe.form,
        maxRedirects: 0,
        failOnStatusCode: false,
    });

    return { status: response.status(), body: (await response.text()).slice(0, 600) };
}

export async function upload(
    page: Page,
    path: string,
    fields: Record<string, number | string>,
    file: Upload,
    method = 'POST',
): Promise<Outcome> {
    const response = await page.request.fetch(path, {
        method,
        headers: await csrfHeaders(page),
        multipart: { ...fields, file },
        maxRedirects: 0,
        failOnStatusCode: false,
    });

    return { status: response.status(), body: (await response.text()).slice(0, 600) };
}

export function verdict(probe: Probe, outcome: Outcome, role: string): boolean {
    const pass = probe.expect.includes(outcome.status);
    const columns = [
        probe.flow,
        probe.method,
        probe.path,
        role,
        `expected=${probe.expect.join('|')}`,
        `actual=${outcome.status}`,
        pass ? 'OK' : 'MISMATCH',
        outcome.body.replace(/\s+/g, ' ').slice(0, 200),
    ];
    record(columns.join(' | '));

    return pass;
}

/**
 * Records the probe and then fails with the observed status and body, so a mismatch is readable in the
 * report without opening the evidence log.
 */
export async function assertProbe(page: Page, probe: Probe, role: string): Promise<Outcome> {
    const outcome = await send(page, probe);
    const pass = verdict(probe, outcome, role);

    if (!pass) {
        throw new Error(`${probe.flow} (${probe.label}) as ${role}: expected ${probe.expect.join('|')}, got ${outcome.status}. Body: ${outcome.body}`);
    }

    return outcome;
}
