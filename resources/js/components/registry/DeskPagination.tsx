import { useState } from 'react';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';

/** Where the page sits: its record window inside the whole match, and its place in the run of pages. */
export type PageWindow = {
    current: number;
    last: number;
    from: number | null;
    to: number | null;
};

/**
 * The pager every register table shares. It states the records the page holds, the page of pages it
 * is, and the two links that move it, so a short table never looks like the whole register. A page
 * link reloads only the props the table reads, then returns focus wherever the table asked.
 */
export function DeskPagination({ window, previous, next, total, item, only, onDone }: {
    window: PageWindow;
    previous: string | null;
    next: string | null;
    total: number;
    item: string;
    only?: string[];
    onDone?: () => void;
}) {
    const [pending, setPending] = useState(false);
    const shown = window.from === null ? `no ${item}` : `${window.from}–${window.to} of ${total} ${item}`;
    const leave = () => setPending(true);
    const arrive = () => setPending(false);

    return (
        <div className="flex flex-wrap items-center justify-between gap-3">
            <p role="status" className="text-[13px] text-ink-500">
                {`Showing ${shown} · Page ${window.current} of ${window.last}`}
            </p>
            <Pagination className="mx-0 w-auto">
                <PaginationContent>
                    {previous && (
                        <PaginationItem>
                            <PaginationPrevious
                                href={previous}
                                only={only}
                                preserveScroll
                                preserveState
                                onStart={leave}
                                onFinish={arrive}
                                onSuccess={onDone}
                            />
                        </PaginationItem>
                    )}
                    {next && (
                        <PaginationItem>
                            <PaginationNext
                                href={next}
                                only={only}
                                preserveScroll
                                preserveState
                                onStart={leave}
                                onFinish={arrive}
                                onSuccess={onDone}
                            />
                        </PaginationItem>
                    )}
                </PaginationContent>
            </Pagination>
            {pending && <p role="status" className="text-[13px] text-ink-500">Loading page…</p>}
        </div>
    );
}
