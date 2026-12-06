import { useId, type ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { MountedDialog } from '@/components/ui/overlays/MountedDialog';

interface DrawerProps {
    title: string;
    subtitle?: string;
    icon?: string;
    monoSubtitle?: boolean;
    footer?: ReactNode;
    close: () => void;
    children: ReactNode;
}

export function Drawer({
    title,
    subtitle,
    icon,
    monoSubtitle = false,
    footer,
    close,
    children,
}: DrawerProps) {
    const id = useId();

    return (
        <MountedDialog
            labelledBy={id}
            close={close}
            className="fixed inset-y-0 right-0 left-auto m-0 h-dvh max-h-dvh w-full max-w-xl overflow-auto scroll-pt-[4.5rem] scroll-pb-[5.5rem] bg-white p-0 text-slate-800 shadow-xl backdrop:bg-slate-900/45"
        >
            <header className="sticky top-0 z-10 flex items-start justify-between gap-3 border-b border-ink-100 bg-white px-5 py-4">
                <div className="flex items-center gap-3">
                    {icon && (
                        <span className="flex h-10 w-10 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                            <Icon name={icon} className="h-5 w-5" />
                        </span>
                    )}
                    <div>
                        <h2 id={id} className="text-[15px] font-semibold">
                            {title}
                        </h2>
                        {subtitle && (
                            <p
                                className={
                                    monoSubtitle
                                        ? 'mt-0.5 font-mono text-[12px] text-ink-500'
                                        : 'mt-0.5 text-[13px] text-ink-500'
                                }
                            >
                                {subtitle}
                            </p>
                        )}
                    </div>
                </div>
                <button
                    type="button"
                    className="btn btn-ghost btn-sm"
                    aria-label="Close panel"
                    onClick={close}
                >
                    <Icon name="close" className="size-4" />
                </button>
            </header>
            <div className="space-y-4 p-5">{children}</div>
            {footer && (
                <div className="sticky bottom-0 flex justify-end gap-2 border-t border-ink-100 bg-white p-4">
                    {footer}
                </div>
            )}
        </MountedDialog>
    );
}
