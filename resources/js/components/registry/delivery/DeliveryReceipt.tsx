import { useEffect, useRef } from 'react';

/** Receipt banner for the desk flash written by the intake, roster and copy endpoints. */
export function DeliveryReceipt({ text }: { text: string }) {
    const notice = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        notice.current?.focus();
    }, [text]);

    return (
        <p
            ref={notice}
            role="status"
            tabIndex={-1}
            className="rounded-xl border border-brand-200 bg-brand-50/70 px-3.5 py-3 text-[13px] leading-relaxed text-brand-900"
        >
            {text}
        </p>
    );
}
