import { Head } from '@inertiajs/react';
import { AssignmentsFeedback } from '@/components/student/AssignmentsFeedback';
import { AssignmentsRegister } from '@/components/student/AssignmentsRegister';
import { AssignmentsRules } from '@/components/student/AssignmentsRules';
import { AssignmentsSubmissions } from '@/components/student/AssignmentsSubmissions';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentAssignmentsData } from '@/types/student/assignments';
import type { ReactNode } from 'react';

/** The three-up row keeps one column per card that survives, so a lone card still fills the row. */
const SIDEBAR_COLUMNS = new Map([
    [1, ''],
    [2, 'xl:grid-cols-2'],
    [3, 'xl:grid-cols-3'],
]);

/** A destination the server could not compute means the control is absent, never disabled. */
function headerActions(calendarHref: string | null): ReactNode[] | undefined {
    if (calendarHref === null) {
        return undefined;
    }

    return [
        <Action key="calendar" icon="calendar" href={calendarHref}>
            Academic calendar
        </Action>,
    ];
}

/**
 * The prototype's `grid grid-cols-1 gap-5 xl:grid-cols-3` shell (`student-assignments.js:51`), in its card
 * order. A card the read model cannot back is absent and the column count follows the survivors, the way
 * `RecordMeasures.tsx:47` sizes its row, so a lone card keeps the whole width instead of a third of it.
 */
function sideCards(assignments: StudentAssignmentsData): ReactNode {
    const { feedback, rules, submissions } = assignments;
    const cards: ReactNode[] = [];

    if (rules !== null) {
        cards.push(<AssignmentsRules key="rules" rules={rules} />);
    }

    if (submissions.length > 0) {
        cards.push(<AssignmentsSubmissions key="submissions" rows={submissions} />);
    }

    if (feedback.length > 0) {
        cards.push(<AssignmentsFeedback key="feedback" rows={feedback} />);
    }

    if (cards.length === 0) {
        return null;
    }

    return (
        <div className={`grid grid-cols-1 gap-5 ${SIDEBAR_COLUMNS.get(cards.length) ?? ''}`}>
            {cards}
        </div>
    );
}

export default function Assignments({ assignments }: { assignments: StudentAssignmentsData }) {
    const { calendarHref, description, note, rows } = assignments;

    return (
        <main>
            <Head title="Assignments" />
            <PageHeader
                eyebrow="Assessment"
                title="Assignments"
                description={description}
                actions={headerActions(calendarHref)}
            />
            <div className="space-y-5">
                <AssignmentsRegister
                    rows={rows}
                    outstanding={assignments.outstanding}
                    outstandingLabel={assignments.outstandingLabel}
                />
                {sideCards(assignments)}
                {rows.length > 0 && (
                    <Note tone="sky">{note}</Note>
                )}
            </div>
        </main>
    );
}
