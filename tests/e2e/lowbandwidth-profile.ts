import type { Page, Request, Route } from '@playwright/test';
import { existsSync, statSync } from 'node:fs';
import { join, normalize } from 'node:path';

/**
 * Reads a private, signed address the way the page reads it, so the signature and cookies are the app's own.
 */
export async function fetchInPage(page: Page, href: string | null) {
    return page.evaluate(async (address) => {
        const answer = await fetch(address!);

        return {
            status: answer.status,
            type: answer.headers.get('content-type') ?? '',
            disposition: answer.headers.get('content-disposition') ?? '',
            body: await answer.text(),
        };
    }, href);
}

/** One copy the browser itself is holding, read out of the Cache Storage entry the app wrote. */
export type DeviceCopy = { filename: string; bytes: number; body: string };

/**
 * Lists every material copy this browser kept, under whatever owner the app filed it under.
 *
 * The library's own entry headers are read rather than the request URL, because the header is what the
 * app stamps to make a stored copy self-describing.
 */
export async function deviceCopies(page: Page): Promise<DeviceCopy[]> {
    return page.evaluate(async (prefix) => {
        const copies: DeviceCopy[] = [];
        for (const name of await caches.keys()) {
            if (!name.startsWith(prefix)) {
                continue;
            }
            const library = await caches.open(name);
            for (const key of await library.keys()) {
                const stored = await library.match(key);
                if (!stored) {
                    continue;
                }
                copies.push({
                    filename: decodeURIComponent(stored.headers.get('adin-material-filename') ?? ''),
                    bytes: Number(stored.headers.get('content-length') ?? '-1'),
                    body: await stored.text(),
                });
            }
        }

        return copies;
    }, 'adin-saved-materials:');
}

/**
 * A classroom link, not a laptop on fibre: 350 ms round trip and one megabit both ways.
 *
 * The figure is written down rather than discovered, because the ticket asks for a low-bandwidth profile and
 * a profile has to be named before it can be checked against.
 */
export const LOW_BANDWIDTH = { latencyMs: 350, kilobitsPerSecond: 1_000, uploadKilobitsPerSecond: 512 };

export type SlowLink = {
    /** Requests the profile held for at least its round trip, which is the proof the profile was applied. */
    profiled: () => number;
    /** Wall time of the slowest profiled request, in milliseconds. */
    slowest: () => number;
    /** The few requests the profile held longest, with the address each one was paid for. */
    slowspots: () => string;
    /** Bytes the profile charged transfer time for — the scripts and styles the visit had to pull down. */
    transferred: () => number;
    stop: () => Promise<void>;
};

const sizes = new Map<string, number | null>();

/** The file the harness's router serves for this address, which is the number of bytes the link must carry. */
function servedBytes(pathname: string): number | null {
    if (!sizes.has(pathname)) {
        const candidate = normalize(join('public', decodeURIComponent(pathname)));
        sizes.set(pathname, candidate.startsWith(join('public', 'build')) && existsSync(candidate)
            ? statSync(candidate).size
            : null);
    }

    return sizes.get(pathname) ?? null;
}

/**
 * Milliseconds one body takes at this rate.
 *
 * `bytes × 8` is bits, `÷ 1000` is kilobits, and `÷ kilobitsPerSecond × 1000` turns the resulting seconds
 * back into milliseconds — the two thousands cancel, so the charge is `bytes × 8 / rate`. A 492,850-byte
 * bundle chunk costs 3,943 ms at one megabit, which is what the harness's own server already takes for it.
 */
function transferMs(bytes: number, kilobitsPerSecond: number): number {
    return Math.round((bytes * 8) / kilobitsPerSecond);
}

/**
 * Writes the leg a journey reached and the seconds since it started, so a run explains its own cost.
 */
export function pace(): (label: string) => void {
    const began = Date.now();

    return (label: string) => console.log(`LEG ${label} +${Math.round((Date.now() - began) / 1000)}s`);
}

/** The numbers the profile actually charged, recorded with the run rather than quoted from the constants. */
export function charge(link: SlowLink): void {
    console.log(`SLOWLINK profiled=${link.profiled()} bytes=${link.transferred()} held=${link.slowest()}ms`);
    console.log(`SLOWSPOTS ${link.slowspots()}`);
}

/**
 * Releases a held request, tolerating one the browser has already answered.
 *
 * A journey that reloads or navigates away abandons requests still inside their hold, and Playwright then
 * refuses the release. Measured: the study journey's own assignment reload tripped exactly this while every
 * application assertion had passed, so the refusal is reported as the profile's problem, never the app's.
 */
async function release(route: Route): Promise<void> {
    try {
        await route.continue();
    } catch (error) {
        if (!String(error).includes('Route is already handled')) {
            throw error;
        }
    }
}

/**
 * Runs a page's own traffic through a slow link.
 *
 * Every request is held for its round trip, and a request whose body the server can be pointed at — a built
 * script or stylesheet, or an upload — is held for as long as those bytes take at the profile rate. The delay
 * is charged before the request is released, so a request's wall time is latency plus transfer rather than a
 * byte-by-byte drip: this measures whether the journey survives a thin pipe, not TCP's ramp-up, and it models
 * no packet loss.
 *
 * The application's service worker has to be blocked for this to see anything at all. Once it controls the
 * page it answers the shell's own requests from its cache, and a cached response never reaches the network
 * layer the profile is installed on — measured, not assumed: an unblocked page handed the profile zero
 * requests while a blocked page held its navigation for the full delay.
 */
export async function slowLink(page: Page, profile = LOW_BANDWIDTH): Promise<SlowLink> {
    const origin = new URL(page.url()).origin;
    const opened = new Map<Request, number>();
    const held = new Map<string, number>();
    let bytes = 0;

    const started = (_: Request) => opened.set(_, Date.now());
    const finished = (request: Request) => {
        const from = opened.get(request);
        if (from !== undefined) {
            opened.delete(request);
            held.set(request.url().replace(origin, ''), Date.now() - from);
        }
    };
    page.on('request', started);
    page.on('requestfinished', finished);

    const hook = page.route('**/*', async (route) => {
        const request = route.request();
        if (!request.url().startsWith(`${origin}/`)) {
            await route.continue();

            return;
        }
        const download = servedBytes(new URL(request.url()).pathname);
        if (download !== null) {
            bytes += download;
        }
        const upload = request.postDataBuffer()?.length ?? 0;
        const wait = profile.latencyMs
            + transferMs(download ?? 0, profile.kilobitsPerSecond)
            + transferMs(upload, profile.uploadKilobitsPerSecond);
        await new Promise((done) => setTimeout(done, wait));
        await release(route);
    });

    return {
        profiled: () => [...held.values()].filter((ms) => ms >= profile.latencyMs).length,
        slowest: () => Math.max(0, ...held.values()),
        slowspots: () => [...held.entries()].sort(([, a], [, b]) => b - a).slice(0, 4)
            .map(([path, ms]) => `${ms}ms ${path}`)
            .join(' | '),
        transferred: () => bytes,
        stop: async () => {
            page.off('request', started);
            page.off('requestfinished', finished);
            await hook;
            // A journey that ran out of its budget has already lost the page it is taken apart from.
            if (!page.isClosed()) {
                await page.unroute('**/*');
            }
        },
    };
}
