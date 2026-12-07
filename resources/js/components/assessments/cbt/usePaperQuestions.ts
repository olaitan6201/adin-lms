import { useCallback, useEffect, useState } from 'react';
import type { CbtPaper, CbtPaperQuestion } from '@/types/assessments/cbtDesk';

export type PaperStatus = 'idle' | 'loading' | 'ready' | 'failed';

type Loaded = {
    url: string;
    questions: CbtPaperQuestion[];
    truncated: boolean;
    failed: boolean;
};

/** The paper lookup for one course and the banks its paper is chosen out of; null until both exist. */
export function paperQuestionsHref(base: string, offering: string, banks: string[]): string | null {
    if (offering === '' || banks.length === 0) {
        return null;
    }

    const search = banks.map((bank) => `banks[]=${encodeURIComponent(bank)}`).join('&');

    return `${base}?offering=${encodeURIComponent(offering)}&${search}`;
}

/**
 * The questions of the banks a draft paper is choosing from, refetched whenever the lookup address
 * changes — which is how a palette change is followed — and on demand after a failed load.
 */
export function usePaperQuestions(url: string | null): {
    questions: CbtPaperQuestion[];
    truncated: boolean;
    status: PaperStatus;
    reload: () => void;
} {
    const [loaded, setLoaded] = useState<Loaded | null>(null);
    const [attempt, setAttempt] = useState(0);

    const reload = useCallback(() => setAttempt((current) => current + 1), []);

    useEffect(() => {
        if (url === null) {
            return;
        }

        let active = true;
        const controller = new AbortController();

        const settle = (questions: CbtPaperQuestion[], truncated: boolean, failed: boolean): void => {
            if (active) {
                setLoaded({ url, questions, truncated, failed });
            }
        };

        fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('Lookup failed'))))
            .then((payload: CbtPaper) => settle(payload.questions ?? [], payload.truncated === true, false))
            .catch(() => settle([], false, true));

        return () => {
            active = false;
            controller.abort();
        };
    }, [url, attempt]);

    if (url === null) {
        return { questions: [], truncated: false, status: 'idle', reload };
    }

    if (loaded === null || loaded.url !== url) {
        return { questions: [], truncated: false, status: 'loading', reload };
    }

    return {
        questions: loaded.questions,
        truncated: loaded.truncated,
        status: loaded.failed ? 'failed' : 'ready',
        reload,
    };
}
