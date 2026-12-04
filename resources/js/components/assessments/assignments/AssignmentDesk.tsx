import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { AssignmentForm } from '../admin/AssignmentForm';
import { AssignmentMarking } from '../admin/AssignmentMarking';
import { AssignmentList } from './AssignmentList';
import { MarkingQueue } from './MarkingQueue';
import { RulesAndFeedback } from './RulesAndFeedback';
import { exportSheet } from '@/lib/csv';
import type {
    AssignmentDeskData,
    DeskAssignment,
    DeskSubmission,
} from '@/types/assessments/assignments';

export type AssignmentDeskProps = AssignmentDeskData & {
    title: string;
    description: string;
    sections: [string, string, string];
};

export function AssignmentDesk({
    assignments,
    queue,
    awaiting,
    defaults,
    formats,
    itemLookup,
    filterLookup,
    store,
    title,
    description,
    sections,
}: AssignmentDeskProps) {
    const [tab, setTab] = useState(0);
    const [form, setForm] = useState<DeskAssignment | 'new'>();
    const [mark, setMark] = useState<DeskSubmission>();
    const [filter, setFilter] = useState<{ id: string; title: string } | null>(null);

    function changeTab(index: number) {
        setFilter(null);
        setTab(index);
    }

    function openMarking(assignment: DeskAssignment) {
        setFilter({ id: assignment.id, title: assignment.title });
        setTab(1);
    }

    function report() {
        exportSheet(
            'marking-report',
            ['Assignment', 'Course', 'Submissions', 'Late', 'Marked'],
            assignments.map((row) => [
                row.title,
                row.course,
                row.submissions,
                row.late,
                row.marked,
            ]),
        );
    }

    return (
        <>
            <PageHeader
                eyebrow="Assessment"
                title={title}
                description={description}
                actions={
                    <>
                        <Action icon="chart" onClick={report}>
                            Marking report
                        </Action>
                        <Action variant="primary" icon="plus" onClick={() => setForm('new')}>
                            New assignment
                        </Action>
                    </>
                }
            />
            <Sections
                labels={sections}
                counts={[assignments.length, awaiting]}
                active={tab}
                change={changeTab}
            />
            {tab === 0 && (
                <AssignmentList
                    rows={assignments}
                    edit={(row) => setForm(row as DeskAssignment | 'new')}
                    openMarking={(row) => openMarking(row as DeskAssignment)}
                />
            )}
            {tab === 1 && (
                <MarkingQueue
                    rows={queue}
                    awaiting={awaiting}
                    assignments={assignments}
                    filterLookup={filterLookup}
                    filter={filter}
                    changeFilter={setFilter}
                    open={(row) => setMark(row as DeskSubmission)}
                />
            )}
            {tab === 2 && <RulesAndFeedback latePenalty={defaults.latePenalty} />}
            <Note>
                A submission receipt is issued on upload and every score change is retained with the reason and
                the author.
            </Note>
            {form && (
                <AssignmentForm
                    key={form === 'new' ? form : form.id}
                    row={form}
                    store={store}
                    itemLookup={itemLookup}
                    defaults={defaults}
                    formats={formats}
                    close={() => setForm(undefined)}
                />
            )}
            {mark && (
                <AssignmentMarking
                    key={mark.id}
                    row={mark}
                    assignment={assignments.find((entry) => entry.id === mark.assignmentId)?.title ?? null}
                    close={() => setMark(undefined)}
                />
            )}
        </>
    );
}
