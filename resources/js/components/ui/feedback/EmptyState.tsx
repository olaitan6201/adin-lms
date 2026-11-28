import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';

export function EmptyState({ title, description, action, icon: iconName = 'inbox' }: {
    title: string;
    description?: string;
    action?: ReactNode;
    icon?: string;
}) {
    return (
        <div className="flex flex-col items-center justify-center gap-3 px-6 py-12 text-center">
            <span className="rounded-2xl bg-ink-50 p-3 text-ink-400" aria-hidden="true">
                <Icon name={iconName} className="size-6" />
            </span>
            <div>
                <p className="text-sm font-semibold text-ink-800">{title}</p>
                {description && (
                    <p className="mx-auto mt-1 max-w-sm text-[13px] leading-relaxed text-ink-500">{description}</p>
                )}
            </div>
            {action}
        </div>
    );
}
