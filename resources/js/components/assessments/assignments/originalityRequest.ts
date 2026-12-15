import type { OriginalityReport } from '@/types/assessments/originality';

/**
 * A similarity report the marker could not read.
 *
 * The report door is the marking door, so an answer of 401/403/419 says something the marker needs to act on
 * rather than a page to reload. Each case is stated in those terms; nothing here guesses at the report.
 */
export class OriginalityReadError extends Error {}

/** Why the door stayed shut, in the terms the marker can check. */
const refusals: Record<number, string> = {
    401: 'Your session has expired. Sign in again to read this report.',
    403: 'You no longer hold the marking right for this assignment, so the report is closed to you.',
    404: 'This hand-in is no longer on the desk.',
    419: 'Your session has expired. Reload the desk before asking for the report again.',
    429: 'Too many requests just now. Wait a moment and ask for the report again.',
};

/**
 * One report, read on demand from the row's own `originalityUrl`.
 *
 * `no-store` on the route is honoured by `cache: 'no-store'`: a report beside a re-hand-in has to be the new
 * one. A response that is not JSON is treated as a failure rather than rendered, because an HTML body here
 * means a login page rather than a report.
 */
export async function requestOriginalityReport(url: string, signal: AbortSignal): Promise<OriginalityReport> {
    const response = await fetch(url, {
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
        headers: { Accept: 'application/json' },
    });

    if (!response.ok) {
        throw new OriginalityReadError(refusals[response.status] ?? 'The report could not be read. Try again in a moment.');
    }

    if (!response.headers.get('content-type')?.includes('application/json')) {
        throw new OriginalityReadError('No report came back. Reload the desk and ask for it again.');
    }

    const report = await response.json();

    return report as OriginalityReport;
}
