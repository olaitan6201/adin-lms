import { useEffect, useLayoutEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icons/Icon';

type ToastTone = 'emerald' | 'amber' | 'rose' | 'sky';

const tones = {
    emerald: 'border-brand-200 bg-brand-50 text-brand-900',
    amber: 'border-amber-200 bg-amber-50 text-amber-900',
    rose: 'border-rose-200 bg-rose-50 text-rose-900',
    sky: 'border-sky-200 bg-sky-50 text-sky-900',
} as const;

type ToastItem = {
    id: number;
    message: string;
    tone: ToastTone;
};

let items: ToastItem[] = [];
let nextId = 1;
const subscribers = new Set<() => void>();

function dismiss(item: ToastItem): void {
    items = items.filter((existing) => existing.id !== item.id);
    subscribers.forEach((rerender) => rerender());
}

/** Raise the prototype's popup notification: bottom-right stack, auto-dismissed after 3.8s. */
export function toast(message: string, tone: ToastTone = 'emerald'): void {
    const item = {
        id: nextId++,
        message,
        tone,
    };
    items = [...items, item];
    subscribers.forEach((rerender) => rerender());
    window.setTimeout(() => dismiss(item), 3800);
}

/**
 * The fixed bottom-right stack that renders the raised notifications. It is a manual
 * popover promoted on every raise, so a toast paints in the top layer above open
 * dialogs the way the prototype's notification does.
 */
export function Toaster() {
    const stack = useRef<HTMLDivElement>(null);
    const [, rerender] = useState(0);

    useEffect(() => {
        function onRaised() {
            rerender((current) => current + 1);
        }

        subscribers.add(onRaised);
        return () => {
            subscribers.delete(onRaised);
        };
    }, []);

    useLayoutEffect(() => {
        const root = stack.current;
        if (!root || items.length === 0) {
            return;
        }

        if (root.matches(':popover-open')) {
            root.hidePopover();
        }

        root.showPopover();
    });

    if (items.length === 0) {
        return null;
    }

    return (
        <div
            ref={stack}
            popover="manual"
            className="pointer-events-none fixed top-auto left-auto right-5 bottom-5 m-0 flex w-[min(92vw,380px)] flex-col gap-2 bg-transparent"
            role="status"
            aria-live="polite"
        >
            {items.map((item) => (
                <div
                    key={item.id}
                    className={`pointer-events-auto flex items-start gap-2.5 rounded-xl border px-3.5 py-3 text-[13px] shadow-lift animate-fade-up ${tones[item.tone]}`}
                >
                    <Icon
                        name={item.tone === 'rose' || item.tone === 'amber' ? 'alert' : 'check'}
                        className="mt-0.5 size-4 shrink-0"
                    />
                    <span>{item.message}</span>
                </div>
            ))}
        </div>
    );
}
