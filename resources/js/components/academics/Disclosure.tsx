import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';

export function Disclosure({ label, children, className = '' }: { label: string; children: ReactNode; className?: string }) {
    return (
        <details className={`group/disclosure ${className}`}>
            <summary className="flex min-h-11 list-none cursor-pointer items-center gap-2 py-3 text-sm font-medium text-ink-700 hover:text-ink-900 focus-visible:outline-ring">
                <Icon
                    name="chevronDown"
                    className="size-4 shrink-0 text-ink-500 transition-transform group-open/disclosure:rotate-180"
                />
                <span>{label}</span>
            </summary>
            <div className="pt-1">{children}</div>
        </details>
    );
}
