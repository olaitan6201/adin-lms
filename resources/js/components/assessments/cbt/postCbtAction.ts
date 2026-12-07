/** A reuse action the desk refused, with the field messages it answered when it has any. */
export class CbtActionError extends Error {
    constructor(message: string, public fields: Record<string, string> = {}) {
        super(message);
    }
}

/** Laravel keeps this cookie in step with the session, so a raw fetch has to send it back itself. */
function csrfToken(): string | null {
    const cookie = document.cookie
        .split('; ')
        .find((entry) => entry.startsWith('XSRF-TOKEN='));

    if (cookie === undefined) {
        return null;
    }

    return decodeURIComponent(cookie.slice('XSRF-TOKEN='.length));
}

async function readPayload(response: Response): Promise<Record<string, unknown>> {
    try {
        const parsed: unknown = await response.json();

        return typeof parsed === 'object' && parsed !== null
            ? (parsed as Record<string, unknown>)
            : {};
    } catch {
        return {};
    }
}

/** The first message offered for each field, which is the sentence a lecturer can act on. */
function fieldMessages(payload: Record<string, unknown>): Record<string, string> {
    const stated = payload.errors;

    if (typeof stated !== 'object' || stated === null) {
        return {};
    }

    const flat: Record<string, string> = {};

    Object.entries(stated as Record<string, unknown>).forEach(([name, messages]) => {
        const first = Array.isArray(messages) ? messages[0] : messages;

        if (typeof first === 'string') {
            flat[name] = first;
        }
    });

    return flat;
}

function refusal(status: number, payload: Record<string, unknown>): string {
    const first = Object.values(fieldMessages(payload))[0];

    if (typeof first === 'string') {
        return first;
    }

    if (status === 401 || status === 419) {
        return 'Your session has expired. Sign in again and try once more.';
    }

    if (status === 403) {
        return 'You are not allowed to copy that record.';
    }

    if (status === 404) {
        return 'That record is no longer one you can copy from here.';
    }

    if (status === 429) {
        return 'Too many attempts in a row. Wait a moment and try again.';
    }

    return 'The desk could not carry out that copy. Check the choice and try again.';
}

/**
 * Post one of the desk's reuse actions and read the record it answers with. These actions return JSON
 * instead of a redirect, so the draft the lecturer is editing stays on the page.
 */
export async function postCbtAction<T>(url: string, data: Record<string, string>): Promise<T> {
    const token = csrfToken();
    const response = await fetch(url, {
        method: 'POST',
        credentials: 'same-origin',
        cache: 'no-store',
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            ...(token === null ? {} : { 'X-XSRF-TOKEN': token }),
        },
        body: JSON.stringify(data),
    });
    const payload = await readPayload(response);

    if (!response.ok) {
        throw new CbtActionError(refusal(response.status, payload), fieldMessages(payload));
    }

    return payload as T;
}
