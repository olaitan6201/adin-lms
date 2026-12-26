import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';

export function BackLink({ href, children }: { href: string; children: ReactNode }) {
    // A failed visit would otherwise leave the page unchanged with no feedback.
    function loadDestination() {
        window.location.assign(href);
    }

    return (
        <Link
            href={href}
            onNetworkError={loadDestination}
            onHttpException={loadDestination}
            className="mb-2 inline-flex min-h-9 items-center gap-1 text-[13px] font-medium text-ink-500 transition-colors hover:text-ink-800"
        >
            <Icon name="chevronLeft" className="size-4" />
            {children}
        </Link>
    );
}
