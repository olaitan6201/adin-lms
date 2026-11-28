import type { ComponentPropsWithRef, ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';

const tones = {
    sky: { box: 'border-sky-200 bg-sky-50/70 text-sky-900', icon: 'info' },
    amber: { box: 'border-amber-200 bg-amber-50/70 text-amber-900', icon: 'alert' },
    emerald: { box: 'border-brand-200 bg-brand-50/70 text-brand-900', icon: 'check' },
    rose: { box: 'border-rose-200 bg-rose-50/70 text-rose-900', icon: 'alert' },
} as const;

export type NoteTone = keyof typeof tones;

export function Note({
    children,
    amber = false,
    tone,
    ...rest
}: {
    children: ReactNode;
    amber?: boolean;
    tone?: NoteTone;
} & Omit<ComponentPropsWithRef<'div'>, 'children'>) {
    const style = tones[tone ?? (amber ? 'amber' : 'sky')];

    return (
        <div className={`flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-[13px] leading-relaxed ${style.box}`} {...rest}>
            <Icon name={style.icon} className="mt-0.5 size-4 shrink-0" />
            <span>{children}</span>
        </div>
    );
}
