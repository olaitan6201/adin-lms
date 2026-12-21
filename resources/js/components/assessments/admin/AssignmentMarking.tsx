import { router } from '@inertiajs/react';
import { useId, useState } from 'react';
import { Label } from '@/components/ui/label';
import { SubmissionReturnForm } from '../assignments/SubmissionReturnForm';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import { Drawer } from '../Drawer';
import { RubricMarking } from '../assignments/RubricMarking';
import { SubmittedWorkCard } from '../assignments/SubmittedWorkCard';
import { OriginalityBadge } from '../assignments/OriginalityBadge';
import { OriginalityReport } from '../assignments/OriginalityReport';
import type { DeskSubmission } from '@/types/assessments/assignments';

export function AssignmentMarking({
    row,
    assignment,
    queue,
    openRow,
    close,
}: {
    row: DeskSubmission;
    assignment: string | null;
    /** The hand-ins on this desk, so a matched pair can be opened rather than named. */
    queue: readonly DeskSubmission[];
    openRow: (row: DeskSubmission) => void;
    close: () => void;
}) {
    const { notify } = useWorkspaceOverlays();
    const rubric = row.rubric ?? [];
    const marked = row.status === 'marked';
    const feedbackId = useId();
    const [levels, setLevels] = useState<Record<string, string>>({});
    const [points, setPoints] = useState('');
    const [feedback, setFeedback] = useState('');
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);

    function choose(criterion: string, level: string) {
        setLevels((current) => ({
            ...current,
            [criterion]: level,
        }));
    }

    function save() {
        const selections = rubric.map((criterion) => ({
            criterion: criterion.id,
            level: levels[criterion.id] ?? '',
        }));

        router.post(
            row.mark,
            {
                ...(rubric.length ? { selections } : { points }),
                feedback,
                reason: 'Mark saved.',
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    notify('Mark saved.');
                    close();
                },
                onError: (failures) => {
                    setErrors(failures);
                    notify('Check the mark before saving.');
                },
            },
        );
    }

    function returned() {
        notify('Feedback returned.');
        close();
    }

    return (
        <Drawer
            title={row.student}
            subtitle={
                assignment === null
                    ? `${row.matric} · submitted ${row.submitted}`
                    : `${assignment} · ${row.matric} · submitted ${row.submitted}`
            }
            icon="document"
            monoSubtitle
            close={close}
            footer={
                marked ? undefined : (
                    <Button type="button" disabled={busy} onClick={save}>
                        Save
                    </Button>
                )
            }
        >
            <FormFeedback errors={errors}>
                <div className="flex flex-wrap gap-2">
                    <Badge tone={row.late ? 'amber' : 'emerald'}>{row.late ? 'Late' : 'On time'}</Badge>
                    <Badge tone="slate">
                        Attempt {row.attempt} of {row.attempts}
                    </Badge>
                    {row.receipt && <Badge tone="slate">Receipt issued</Badge>}
                    {marked && <Badge tone="emerald">Marked</Badge>}
                    <OriginalityBadge summary={row.originality} />
                </div>
                {!marked && row.late && row.latePenalty > 0 && (
                    <Note amber>
                        This version arrived late. The saved mark is reduced by {row.latePenalty}% of the item
                        maximum.
                    </Note>
                )}
                <SubmittedWorkCard row={row} />
                <OriginalityReport row={row} queue={queue} openRow={openRow} />
                {marked ? (
                    <Card
                        title={row.returned ? 'Feedback returned' : 'Mark saved'}
                        subtitle="Final — a saved mark cannot be edited"
                    >
                        <p className="tnum text-[15px] font-semibold">
                            {row.score ?? '—'} of {row.maximum}
                        </p>
                        {row.late && row.latePenalty > 0 && (
                            <p className="mt-1 text-[12px] text-amber-700">
                                Late penalty applied: {row.latePenalty}% of the maximum deducted.
                            </p>
                        )}
                        <p className="mt-2 whitespace-pre-wrap text-[13px] text-ink-600">
                            {row.feedback || 'No written feedback was recorded.'}
                        </p>
                        {!row.returned && (
                            <SubmissionReturnForm
                                url={row.return}
                                onSuccess={returned}
                                returnMarkedScript={row.returnMarkedScript}
                            />
                        )}
                    </Card>
                ) : (
                    <>
                        <Card title="Rubric" subtitle="Weighted criteria applied to this submission">
                            <RubricMarking
                                row={row}
                                levels={levels}
                                points={points}
                                choose={choose}
                                setPoints={setPoints}
                            />
                        </Card>
                        <Card title="Written feedback">
                            <Label htmlFor={feedbackId}>Written feedback</Label>
                            <textarea
                                id={feedbackId}
                                name="feedback"
                                className="input h-28 w-full resize-none"
                                placeholder="Written feedback returned to the student"
                                value={feedback}
                                onChange={(event) => setFeedback(event.target.value)}
                            />
                        </Card>
                    </>
                )}
            </FormFeedback>
        </Drawer>
    );
}
