import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { AssignmentList } from '@/components/assessments/assignments/AssignmentList';
import { MarkingQueue } from '@/components/assessments/assignments/MarkingQueue';
import { AssignmentForm } from '@/components/assessments/admin/AssignmentForm';
import { AssignmentMarking } from '@/components/assessments/admin/AssignmentMarking';
import { exportSheet } from '@/lib/csv';
import type {
    AssignmentDeskData,
    DeskAssignment,
    DeskSubmission,
} from '@/types/assessments/assignments';

export default function AdminAssignments({
    assignments,
    queue,
    awaiting,
    defaults,
    formats,
    itemLookup,
    store,
}: AssignmentDeskData) {
    const [tab, setTab] = useState(0);
    const [form, setForm] = useState<DeskAssignment | 'new'>();
    const [mark, setMark] = useState<DeskSubmission>();

    function openMarking(assignment: DeskAssignment) {
        const script = queue.find((candidate) => candidate.assignmentId === assignment.id);
        if (script) {
            setMark(script);
            return;
        }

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
        <div className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Assessment"
                title="Assignments"
                description="Institution-wide view of assignment design, submission volume and marking throughput, all recorded against the offering."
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
                labels={['Assignments', 'Marking queue', 'Rules and feedback']}
                counts={[assignments.length, awaiting]}
                active={tab}
                change={setTab}
            />
            {tab === 0 && (
                <AssignmentList
                    rows={assignments}
                    edit={(row) => setForm(row as DeskAssignment | 'new')}
                    openMarking={(row) => openMarking(row as DeskAssignment)}
                />
            )}
            {tab === 1 && (
                <MarkingQueue rows={queue} awaiting={awaiting} open={(row) => setMark(row as DeskSubmission)} />
            )}
            {tab === 2 && (
                <div className="grid gap-5 xl:grid-cols-2">
                    <Card
                        title="Submission defaults"
                        subtitle="Prefilled for new assignments; each saved assignment keeps its own window and rules"
                    >
                        <dl className="grid gap-3 text-[13px]">
                            <div className="flex justify-between gap-4">
                                <dt className="text-ink-500">Accepted formats</dt>
                                <dd className="font-medium">{defaults.formats.join(', ').toUpperCase()}</dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-ink-500">Maximum upload</dt>
                                <dd className="font-medium">
                                    {(defaults.maxBytes / 1048576).toFixed(1)} MB
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-ink-500">Late work</dt>
                                <dd className="font-medium">
                                    {defaults.allowLate ? 'Accepted until close' : 'Rejected after due time'}
                                </dd>
                            </div>
                            <div className="flex justify-between gap-4">
                                <dt className="text-ink-500">Revisions and group work</dt>
                                <dd className="font-medium">
                                    {defaults.editable ? 'Revisions allowed' : 'One submission'} ·{' '}
                                    {defaults.groupWork ? 'Group' : 'Individual'}
                                </dd>
                            </div>
                        </dl>
                    </Card>
                    <Card title="Feedback and return" subtitle="How marked work reaches the student">
                        <ul className="list-disc space-y-2 pl-5 text-[13px] text-ink-600">
                            <li>A receipt is issued on upload and every script keeps its version history.</li>
                            <li>Every mark is appended with its reason, author and time.</li>
                            <li>Feedback stays hidden until an examiner releases the mark.</li>
                            <li>
                                Rubric marks derive points from the selected levels; plain items take typed points.
                            </li>
                        </ul>
                    </Card>
                </div>
            )}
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
                    close={() => setMark(undefined)}
                />
            )}
        </div>
    );
}