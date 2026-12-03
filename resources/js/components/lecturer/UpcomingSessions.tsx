import { Section } from '@/components/overview/AdminOverviewSection';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerSessionRow } from '@/types/lecturer/overview';

function calendarAction(href: string | null) {
    if (!href) {
        return undefined;
    }

    return (
        <Action
            icon="calendar"
            variant="ghost"
            size="sm"
            href={href}
        >
            Calendar
        </Action>
    );
}

export function UpcomingSessions({ items, href }: { items: readonly LecturerSessionRow[]; href: string | null }) {
    return (
        <Section
            title="Coming up"
            subtitle="Live classes and examinations in the next seven days"
            actions={calendarAction(href)}
        >
            {items.length === 0 ? (
                <EmptyState
                    icon="calendar"
                    title="Nothing scheduled in the next seven days"
                    description="Live classes and examination sittings for your courses appear here as they are timetabled."
                />
            ) : (
                <ol className="relative space-y-4 border-l border-ink-100 pl-5">
                    {items.map((item) => (
                        <li key={item.id} className="relative">
                            <span
                                aria-hidden="true"
                                className="absolute -left-[25px] top-1.5 size-2.5 rounded-full border-2 border-white bg-brand-500"
                            />
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-brand-700">
                                <time dateTime={item.startsAtIso}>{item.startsAt}</time>
                            </p>
                            <p className="mt-1 text-[13.5px] font-medium text-ink-800">{item.title}</p>
                            <p className="mt-0.5 text-xs text-ink-500">{item.meta}</p>
                        </li>
                    ))}
                </ol>
            )}
        </Section>
    );
}
