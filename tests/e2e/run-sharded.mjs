#!/usr/bin/env node
/**
 * Runs the Playwright suites as isolated shards so the browser gate finishes in minutes.
 *
 * Every shard gets its own port, its own SQLite database and its own PHP development server,
 * which keeps record-counting specs from observing another shard's writes.
 */
import { spawn } from 'node:child_process';
import { mkdtempSync } from 'node:fs';
import { resolve } from 'node:path';

// Each shard serves one request at a time, so oversubscribing the machine turns slow responses into timeouts.
const concurrency = Math.max(1, Number(process.env.PORTAL_E2E_JOBS ?? 2));
const basePort = Number(process.env.PORTAL_TEST_PORT ?? 19300);
const defaultShards = Number(process.env.PORTAL_E2E_SHARDS ?? 4);
const targets = process.argv.slice(2).length
    ? process.argv.slice(2)
    : ['playwright.config.ts', 'playwright.academic-core.config.ts:1', 'playwright.placements.config.ts:1'];

function parseTarget(spec) {
    const [config, shards] = spec.split(':');

    return { config, shards: Number(shards ?? defaultShards) };
}

function jobs() {
    let port = basePort;

    return targets.flatMap(parseTarget).flatMap(({ config, shards }) => Array.from({ length: shards }, (_, index) => ({
        label: `${config} shard ${index + 1}/${shards}`,
        port: port++,
        args: ['test', `--config=${config}`, `--shard=${index + 1}/${shards}`],
        run: mkdtempSync(resolve('.agent-work/browser-tests', 'run-')),
    })));
}

function run(job) {
    return new Promise((resolvePromise) => {
        const started = Date.now();
        const child = spawn('node', ['node_modules/@playwright/test/cli.js', ...job.args], {
            env: { ...process.env, PORTAL_TEST_PORT: String(job.port), PORTAL_E2E_RUN: job.run },
            stdio: 'inherit',
        });

        child.on('close', (code) => {
            const minutes = ((Date.now() - started) / 60000).toFixed(1);
            console.log(`\n=== ${job.label} exit=${code ?? 'signal'} ${minutes}m ===`);
            resolvePromise({ label: job.label, code: code ?? 1 });
        });
    });
}

async function main() {
    const queue = jobs();
    const running = new Set();
    const results = [];

    while (queue.length || running.size) {
        while (queue.length && running.size < concurrency) {
            const job = queue.shift();
            const tracker = run(job).then((result) => {
                running.delete(tracker);
                results.push(result);
            });

            running.add(tracker);
        }
        if (running.size) {
            await Promise.race(running);
        }
    }

    const failed = results.filter((result) => result.code !== 0);

    console.log(`\nSharded browser gate: ${results.length - failed.length}/${results.length} shards clean.`);
    failed.forEach((result) => console.log(`failed: ${result.label}`));
    process.exit(failed.length ? 1 : 0);
}

main();
