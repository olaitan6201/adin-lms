import { Head } from '@inertiajs/react';
import { AssignmentsFeedback } from '@/components/student/AssignmentsFeedback';
import { AssignmentsRegister } from '@/components/student/AssignmentsRegister';
import { AssignmentsReviews } from '@/components/student/AssignmentsReviews';
import { AssignmentsRules } from '@/components/student/AssignmentsRules';
import { AssignmentsSubmissions } from '@/components/student/AssignmentsSubmissions';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { StudentAssignmentsData, StudentPeerReviews } from '@/types/student/assignments';
import type { ReactNode } from 'react';

/**
 * The three-up row keeps one column per card that survives, so a lone card still fills the row. Four cards are
 * two columns rather than a strip: a fourth card must not leave three narrow ones and an orphan.
 */
const SIDEBAR_COLUMNS = new Map([
    [1, ''],
    [2, 'xl:grid-cols-2'],
    [3, 'xl:grid-cols-3'],
    [4, 'xl:grid-cols-2'],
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
 * Peer review sits between the learner's own hand-ins and the released marks: it is work owed to somebody
 * else's script, not a mark on their own.
 */
function sideCards(assignments: StudentAssignmentsData, reviews: StudentPeerReviews): ReactNode {
    const { feedback, rules, submissions } = assignments;
    const cards: ReactNode[] = [];

    if (rules !== null) {
        cards.push(<AssignmentsRules key="rules" rules={rules} />);
    }

    if (submissions.length > 0) {
        cards.push(<AssignmentsSubmissions key="submissions" rows={submissions} />);
    }

    if (reviews.assigned.length > 0 || reviews.received.length > 0) {
        cards.push(<AssignmentsReviews key="reviews" reviews={reviews} />);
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

export default function Assignments({ assignments, reviews }: {
    assignments: StudentAssignmentsData;
    reviews: StudentPeerReviews;
}) {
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
                {sideCards(assignments, reviews)}
                {rows.length > 0 && (
                    <Note tone="sky">{note}</Note>
                )}
            </div>
        </main>
    );
}
