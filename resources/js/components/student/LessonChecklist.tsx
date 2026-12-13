import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentChecklistRow, StudentChecklistState } from '@/types/student/courses';

const stateTones: Record<StudentChecklistState, string> = {
    complete: 'emerald',
    'in progress': 'sky',
    available: 'amber',
    locked: 'slate',
};

/**
 * A row is read, not clicked: the register does not open lessons, so nothing here is a link.
 * The prototype's minutes segment has no backing column, so the row carries no duration slot at all.
 */
function ChecklistRow({ row }: { row: StudentChecklistRow }) {
    return (
        <li className="flex items-center gap-3 py-2.5">
            <span className="min-w-0 flex-1">
                <span className="block text-[11px] font-semibold uppercase tracking-wider text-ink-500">
                    {row.sequence}
                </span>
                <span className="mt-0.5 block truncate text-[13px] text-ink-700">{row.title}</span>
            </span>
            <Badge tone={stateTones[row.state]}>{row.stateLabel}</Badge>
        </li>
    );
}

/** A course with nothing published still keeps the card: the switcher has to stay reachable to leave it. */
function checklistBody(rows: readonly StudentChecklistRow[]) {
    if (rows.length === 0) {
        return (
            <EmptyState
                icon="book"
                title="This course has no lessons yet"
                description="Published lessons appear here in order, with what is still to be done."
            />
        );
    }

    return (
        <ul className="divide-y divide-ink-100">
            {rows.map((row) => (
                <ChecklistRow
                    key={row.id}
                    row={row}
                />
            ))}
        </ul>
    );
}

export function LessonChecklist({ code, rows, picker }: {
    code: string;
    rows: readonly StudentChecklistRow[];
    /** Usually the course switcher; it belongs to the card the checklist is in. */
    picker?: ReactNode;
}) {
    return (
        <Section
            title="Lesson checklist"
            subtitle={`${code} · what is still to be done in this course`}
            actions={picker}
        >
            {checklistBody(rows)}
        </Section>
    );
}
