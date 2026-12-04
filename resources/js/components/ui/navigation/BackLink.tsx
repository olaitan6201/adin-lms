import { Link } from '@inertiajs/react';
import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';

export function BackLink({ href, children }: { href: string; children: ReactNode }) {
    return (
        <Link
            href={href}
            className="mb-2 inline-flex items-center gap-1 text-[13px] font-medium text-ink-500 transition-colors hover:text-ink-800"
        >
            <Icon name="chevronLeft" className="size-4" />
            {children}
        </Link>
    );
}
