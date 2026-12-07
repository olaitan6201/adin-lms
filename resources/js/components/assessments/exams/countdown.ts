/**
 * The clock maths the access window is read with.
 *
 * The server owns the deadline and the submission; these functions only say how much of the window is
 * left in the words the timer block prints, and they stop at zero rather than pretending to act.
 */

/** The seconds still on the sitting, never below zero and never past the server's instant. */
export function remainingSeconds(expiresAt: string, now: number): number {
    const deadline = Date.parse(expiresAt);
    if (Number.isNaN(deadline)) {
        return 0;
    }

    return Math.max(0, Math.floor((deadline - now) / 1000));
}

/** `MM:SS` with both halves padded, so 90 minutes reads 90:00 and five minutes reads 05:00. */
export function formatCountdown(seconds: number): string {
    const minutes = String(Math.floor(seconds / 60)).padStart(2, '0');
    const rest = String(seconds % 60).padStart(2, '0');

    return `${minutes}:${rest}`;
}

/**
 * The save stamp beside the aggregate state, from the last acknowledgement the page actually saw.
 *
 * An empty string means nothing has been acknowledged during this visit yet, and the row leaves the
 * stamp out instead of claiming a save that never happened.
 */
export function saveStamp(acknowledgedAt: number | null, now: number): string {
    if (acknowledgedAt === null) {
        return '';
    }

    const minutes = Math.floor(Math.max(0, now - acknowledgedAt) / 60_000);
    if (minutes < 1) {
        return 'just now';
    }

    return `${minutes} min ago`;
}
