import { useEffect, useState } from 'react';

type Loaded<T> = { url: string; data: T | null; failed: boolean };

/**
 * Fetches a desk drawer's JSON record on demand and keeps it tied to the URL that produced it.
 */
export function useCbtRecord<T>(url: string | null): { data: T | null; failed: boolean } {
    const [loaded, setLoaded] = useState<Loaded<T> | null>(null);

    useEffect(() => {
        if (url === null) {
            return;
        }

        let active = true;
        const controller = new AbortController();

        const settle = (data: T | null, failed: boolean): void => {
            if (active) {
                setLoaded({ url, data, failed });
            }
        };

        fetch(url, { headers: { Accept: 'application/json' }, signal: controller.signal })
            .then((response) => (response.ok ? response.json() : Promise.reject(new Error('Record unavailable'))))
            .then((payload: T) => settle(payload, false))
            .catch(() => settle(null, true));

        return () => {
            active = false;
            controller.abort();
        };
    }, [url]);

    if (url === null || loaded === null || loaded.url !== url) {
        return { data: null, failed: false };
    }

    return { data: loaded.data, failed: loaded.failed };
}
