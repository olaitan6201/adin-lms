import { router } from '@inertiajs/react';
import type { PendingVisit } from '@inertiajs/core';
import { useEffect, useRef, useState } from 'react';

/** Same-page saves (schedule, register, code) are not departures; only a new screen or sign-out is. */
function leavesPage(visit: PendingVisit): boolean {
    if (visit.method === 'get') {
        return visit.url.pathname !== window.location.pathname;
    }

    return visit.method === 'post' && visit.url.pathname === '/logout';
}

/**
 * Holds a live session open against accidental navigation. The Inertia `before` event is a
 * cancelable document event; returning false stops the visit before any request is made.
 */
export function useSessionDepartureGuard(active: boolean) {
    const [pending, setPending] = useState<PendingVisit | null>(null);
    const blocked = useRef<PendingVisit | null>(null);
    const bypass = useRef(false);

    useEffect(() => {
        if (!active) {
            return;
        }

        return router.on('before', (event) => {
            if (bypass.current) {
                return;
            }

            const visit = event.detail.visit;
            if (!leavesPage(visit)) {
                return;
            }

            event.preventDefault();
            blocked.current = visit;
            setPending(visit);

            return false;
        });
    }, [active]);

    useEffect(() => {
        if (!active) {
            return;
        }

        function warn(event: BeforeUnloadEvent) {
            event.preventDefault();
            event.returnValue = '';
        }

        window.addEventListener('beforeunload', warn);

        return () => window.removeEventListener('beforeunload', warn);
    }, [active]);

    function cancel() {
        blocked.current = null;
        setPending(null);
    }

    function proceed() {
        const visit = blocked.current;
        if (visit === null) {
            return;
        }

        blocked.current = null;
        setPending(null);
        bypass.current = true;
        router.visit(visit.url.href, {
            method: visit.method,
            data: visit.method === 'get' ? undefined : visit.data,
            headers: visit.headers,
            preserveScroll: visit.preserveScroll,
            preserveState: visit.preserveState,
        });
        bypass.current = false;
    }

    return { pending, cancel, proceed };
}
