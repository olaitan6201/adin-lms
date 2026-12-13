import { Section } from '@/components/overview/AdminOverviewSection';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentUpcomingItem } from '@/types/student/overview';

/** `today` drives the dot and the label colour; the words come from `when`, never from the flag. */
function TimelineEntry({ item }: { item: StudentUpcomingItem }) {
    const dot = item.today ? 'bg-rose-500' : 'bg-brand-500';
    const label = item.today ? 'text-rose-600' : 'text-brand-700';

    return (
        <li className="relative">
            <span
                aria-hidden="true"
                className={`absolute -left-[25px] top-1.5 size-2.5 rounded-full border-2 border-white ${dot}`}
            />
            <p className={`text-[11px] font-semibold uppercase tracking-wider ${label}`}>
                <time dateTime={item.iso}>{item.when}</time>
            </p>
            <p className="mt-1 text-[13.5px] font-medium text-ink-800">{item.title}</p>
            <p className="mt-0.5 text-xs text-ink-500">{item.meta}</p>
        </li>
    );
}

/** Chronological order is the server's decision; the list renders the array as given. */
function agendaBody(items: readonly StudentUpcomingItem[], horizon: string) {
    if (items.length === 0) {
        return (
            <EmptyState
                icon="calendar"
                title={`Nothing is due or scheduled in ${horizon}`}
                description="Live classes, assignment deadlines and examination windows that open soon appear here."
            />
        );
    }

    return (
        <ol className="relative space-y-4 border-l border-ink-100 pl-5">
            {items.map((item) => (
                <TimelineEntry
                    key={item.id}
                    item={item}
                />
            ))}
        </ol>
    );
}

export function ComingUp({ items, subtitle, horizon }: {
    items: readonly StudentUpcomingItem[];
    subtitle: string;
    horizon: string;
}) {
    return (
        <Section
            title="Coming up"
            subtitle={subtitle}
        >
            {agendaBody(items, horizon)}
        </Section>
    );
}
