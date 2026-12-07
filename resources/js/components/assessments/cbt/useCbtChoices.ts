import { useCallback, useEffect, useState } from 'react';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { CbtChoices } from '@/types/assessments/cbtDesk';

export type ChoiceStatus = 'idle' | 'loading' | 'ready' | 'failed';

type Loaded = {
    url: string;
    options: ReferenceOption[];
    failed: boolean;
};

/**
 * The options of one scoped desk lookup, refetched when its address changes and on demand after a
 * write that adds a record to the same list.
 */
export function useCbtChoices(url: string | null): {
    options: ReferenceOption[];
    status: ChoiceStatus;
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

        const settle = (options: ReferenceOption[], failed: boolean): void => {
            if (active) {
                setLoaded({ url, options, failed });
            }
        };

        fetch(url, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
            signal: controller.signal,
        })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('Lookup failed'))))
            .then((payload: CbtChoices) => settle(payload.options ?? [], false))
            .catch(() => settle([], true));

        return () => {
            active = false;
            controller.abort();
        };
    }, [url, attempt]);

    if (url === null) {
        return { options: [], status: 'idle', reload };
    }

    if (loaded === null || loaded.url !== url) {
        return { options: [], status: 'loading', reload };
    }

    return {
        options: loaded.options,
        status: loaded.failed ? 'failed' : 'ready',
        reload,
    };
}
