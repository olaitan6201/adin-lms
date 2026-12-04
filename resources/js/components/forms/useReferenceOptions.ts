import { useEffect, useState } from 'react';
import type { ReferenceOption, ReferenceOptionStatus } from './referenceOptions';

const minimumQuery = 2;

type LookupResult = {
    term: string;
    options: ReferenceOption[];
    status: ReferenceOptionStatus;
};

export function useReferenceOptions(href: string, query: string): {
    options: ReferenceOption[];
    status: ReferenceOptionStatus;
    tooShort: boolean;
} {
    const term = query.trim();
    const tooShort = term.length < minimumQuery;
    const [result, setResult] = useState<LookupResult>({ term: '', options: [], status: 'idle' });

    useEffect(() => {
        if (href === '' || term.length < minimumQuery) {
            return;
        }

        const controller = new AbortController();
        const timer = window.setTimeout(async () => {
            setResult({ term, options: [], status: 'loading' });
            try {
                const search = new URLSearchParams({ q: term });
                const response = await fetch(`${href}?${search.toString()}`, {
                    headers: { Accept: 'application/json' },
                    credentials: 'same-origin',
                    signal: controller.signal,
                });
                if (!response.ok) {
                    throw new Error(`Lookup failed with ${response.status}`);
                }
                const payload = (await response.json()) as { options?: ReferenceOption[] };
                setResult({ term, options: payload.options ?? [], status: 'ready' });
            } catch (error) {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    setResult({ term, options: [], status: 'error' });
                }
            }
        }, 250);

        return () => {
            window.clearTimeout(timer);
            controller.abort();
        };
    }, [href, term]);

    const current = result.term === term ? result : { term, options: [], status: 'idle' as const };

    return { options: current.options, status: current.status, tooShort };
}