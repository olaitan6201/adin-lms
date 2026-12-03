import type { MarkChange } from '@/components/assessments/attendance/registerMarks';
import type { Register } from '@/types/assessments/attendance';

export type MarkPayload = Record<string, { status: string; reason: string | null }>;

export function markPayload(changes: MarkChange[]): MarkPayload {
    return Object.fromEntries(
        changes.map(({ user_id: learner, ...mark }) => [learner, mark]),
    );
}

/** The register payload the drawer edits is the same JSON the register URL serves. */
export async function loadRegister(url: string, signal: AbortSignal): Promise<Register> {
    const response = await fetch(url, {
        headers: { Accept: 'application/json' },
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
    });

    if (!response.ok) {
        throw new Error(`Register request failed with ${response.status}`);
    }

    return (await response.json()) as Register;
}
