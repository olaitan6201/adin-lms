import { router } from '@inertiajs/react';

export class ClassroomSaveError extends Error {
    constructor(public fields: Record<string, string>) {
        super('Check the highlighted fields and try again.');
    }
}

export function postClassroom(url: string, data: Record<string, string | boolean | null>): Promise<void> {
    return new Promise((resolve, reject) => {
        router.post(url, data, {
            preserveScroll: true,
            onSuccess: () => resolve(),
            onError: (errors) => reject(new ClassroomSaveError(errors)),
            onCancel: () => reject(new Error('Save cancelled. Your draft has been kept.')),
            onNetworkError: () => {
                reject(new Error('Connection lost. Your draft has been kept. Check the connection and retry.'));
                return false;
            },
            onHttpException: () => {
                reject(new Error('Unable to save. Your session may have expired. Copy your draft before reloading.'));
                return false;
            },
        });
    });
}

export class ClassroomQuestionError extends Error {
    constructor(message: string, public status: number) {
        super(message);
    }
}

export async function requestClassQuestions(url: string, signal: AbortSignal, data?: { body: string } | { answer: string }) {
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
    const response = await fetch(url, {
        method: data ? ('answer' in data ? 'PATCH' : 'POST') : 'GET',
        credentials: 'same-origin',
        cache: 'no-store',
        signal,
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': token,
        },
        body: data ? JSON.stringify(data) : undefined,
    });

    if (!response.ok) {
        if (response.status === 422) {
            const result = await response.json();
            throw new ClassroomQuestionError(
                result.errors?.body?.[0] ?? result.errors?.answer?.[0] ?? 'Check your message and try again.',
                response.status,
            );
        }

        const messages: Record<number, string> = {
            401: 'Your session has expired. Copy your draft before signing in again.',
            403: 'You no longer have permission to access these questions.',
            404: 'This classroom session is no longer available.',
            419: 'Your session has expired. Copy your draft before reloading.',
            429: 'Too many requests. Wait a moment before trying again.',
        };
        throw new ClassroomQuestionError(
            messages[response.status] ?? 'Questions are unavailable. Check your connection and retry.',
            response.status,
        );
    }

    if (response.redirected || !response.headers.get('Content-Type')?.includes('application/json')) {
        throw new ClassroomQuestionError('No confirmation received. Copy your draft before reloading your session.', response.status);
    }

    if (data) {
        const expected = 'answer' in data ? 200 : 201;
        if (response.status !== expected) {
            throw new ClassroomQuestionError('No confirmation received. Refresh before retrying.', response.status);
        }

        return null;
    }

    return response.json();
}
