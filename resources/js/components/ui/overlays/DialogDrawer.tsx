import { useId, type ReactNode } from 'react';
import { X } from 'lucide-react';
import { MountedDialog } from './MountedDialog';

export function Drawer({
    title,
    subtitle,
    subtitleClassName,
    leading,
    children,
    footer,
    close,
    closeDisabled = false,
    className = '',
    wrapTabFocus,
}: {
    title: string;
    subtitle?: string;
    subtitleClassName?: string;
    leading?: ReactNode;
    children: ReactNode;
    footer?: ReactNode;
    close: () => void;
    closeDisabled?: boolean;
    className?: string;
    wrapTabFocus?: boolean;
}) {
    const heading = useId();

    function dismiss() {
        if (!closeDisabled) {
            close();
        }
    }

    return (
        <MountedDialog
            labelledBy={heading}
            close={dismiss}
            className={`fixed inset-y-0 right-0 left-auto m-0 ml-auto flex h-dvh max-h-dvh w-full max-w-[560px] flex-col bg-white p-0 shadow-xl backdrop:bg-ink-900/45 ${className}`}
            wrapTabFocus={wrapTabFocus}
        >
            <header className="flex shrink-0 items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                <div className="flex min-w-0 items-center gap-3">
                    {leading}
                    <div className="min-w-0 wrap-anywhere">
                        <h2 id={heading} className="text-[15px] font-semibold text-ink-900">
                            {title}
                        </h2>
                        {subtitle && (
                            <p className={`mt-0.5 ${subtitleClassName ?? 'text-[13px] text-ink-500'}`}>
                                {subtitle}
                            </p>
                        )}
                    </div>
                </div>
                <button
                    type="button"
                    className="btn btn-ghost btn-sm shrink-0"
                    aria-label="Close panel"
                    disabled={closeDisabled}
                    onClick={dismiss}
                >
                    <X size={18} aria-hidden="true" />
                </button>
            </header>
            <div className="flex-1 space-y-4 overflow-y-auto p-5 text-sm">{children}</div>
            {footer && <div className="flex shrink-0 justify-end gap-2 border-t border-ink-100 p-4">{footer}</div>}
        </MountedDialog>
    );
}
