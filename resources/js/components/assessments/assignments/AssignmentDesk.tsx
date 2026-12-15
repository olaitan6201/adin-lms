import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { AssignmentDoor } from './AssignmentDoor';
import { AssignmentForm } from '../admin/AssignmentForm';
import { AssignmentMarking } from '../admin/AssignmentMarking';
import { AssignmentList } from './AssignmentList';
import { MarkingQueue } from './MarkingQueue';
import { PendingAssignments } from './PendingAssignments';
import { RulesAndFeedback } from './RulesAndFeedback';
import { exportSheet } from '@/lib/csv';
import type {
    AssignmentDeskData,
    AssignmentSettingsTarget,
    DeskAssignment,
    DeskSubmission,
    PendingAssignmentItem,
} from '@/types/assessments/assignments';

export type AssignmentDeskProps = AssignmentDeskData & {
    title: string;
    description: string;
    sections: [string, string, string];
};

export function AssignmentDesk({
    assignments,
    pending,
    queue,
    awaiting,
    defaults,
    formats,
    itemStore,
    offeringLookup,
    filterLookup,
    title,
    description,
    sections,
}: AssignmentDeskProps) {
    const [tab, setTab] = useState(0);
    const [door, setDoor] = useState(false);
    const [form, setForm] = useState<AssignmentSettingsTarget>();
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

    function openSettings(item: PendingAssignmentItem) {
        setForm(item);
    }

    function editAssignment(assignment: DeskAssignment) {
        setForm(assignment);
    }

    function openDoor() {
        setForm(undefined);
        setDoor(true);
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
                        <Action variant="primary" icon="plus" onClick={openDoor}>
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
                <div className="space-y-5">
                    {pending.length > 0 && (
                        <PendingAssignments
                            rows={pending}
                            configure={openSettings}
                        />
                    )}
                    <AssignmentList
                        rows={assignments}
                        create={openDoor}
                        edit={(row) => editAssignment(row as DeskAssignment)}
                        openMarking={(row) => openMarking(row as DeskAssignment)}
                    />
                </div>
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
            {tab === 2 && <RulesAndFeedback defaults={defaults} />}
            <Note>
                A submission receipt is issued on upload and every score change is retained with the reason and
                the author.
            </Note>
            {door && (
                <AssignmentDoor
                    action={itemStore}
                    offeringLookup={offeringLookup}
                    close={() => setDoor(false)}
                />
            )}
            {form && (
                <AssignmentForm
                    key={form.id}
                    row={form}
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
                    queue={queue}
                    openRow={setMark}
                    close={() => setMark(undefined)}
                />
            )}
        </>
    );
}
