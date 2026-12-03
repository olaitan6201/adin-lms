import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';

type Props = {
    title: string;
    subtitle?: string;
    /** One line that stands for the body while it is collapsed. */
    summary?: string;
    /** A form inside reported field errors, so the header says so while the body is hidden. */
    invalid?: boolean;
    defaultOpen?: boolean;
    children: ReactNode;
};

/**
 * One collapsible card of a desk drawer. The body stays mounted while collapsed because a panel
 * footer submits the form inside it by id, and a hidden field still carries its value.
 */
export function Section({ title, subtitle, summary, invalid = false, defaultOpen = false, children }: Props) {
    return (
        <Collapsible className="card" defaultOpen={defaultOpen}>
            <h2 className="m-0">
                <CollapsibleTrigger asChild>
                    <button
                        className="card-head group w-full cursor-pointer text-left data-[state=closed]:border-b-0"
                        type="button"
                    >
                        <span className="min-w-0 flex-1">
                            <span className="card-title block">{title}</span>
                            {subtitle && <span className="card-subtitle block">{subtitle}</span>}
                        </span>
                        {summary && (
                            <span className="max-w-[45%] truncate text-end text-[12px] text-ink-500 group-data-[state=open]:hidden">
                                {summary}
                            </span>
                        )}
                        {invalid && (
                            <span
                                className="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-medium text-amber-900 group-data-[state=open]:hidden"
                            >
                                Check this section
                            </span>
                        )}
                        <Icon
                            aria-hidden="true"
                            className="size-4 shrink-0 text-ink-500 transition-transform group-data-[state=open]:rotate-180"
                            name="chevronDown"
                        />
                    </button>
                </CollapsibleTrigger>
            </h2>
            <CollapsibleContent className="p-5 pt-4 data-[state=closed]:hidden" forceMount>
                <div className="space-y-4">{children}</div>
            </CollapsibleContent>
        </Collapsible>
    );
}
