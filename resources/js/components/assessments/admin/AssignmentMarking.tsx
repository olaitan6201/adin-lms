import { router } from '@inertiajs/react';
import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import { Drawer } from '../Drawer';
import { RubricMarking } from '../assignments/RubricMarking';
import { SubmittedWorkCard } from '../assignments/SubmittedWorkCard';
import type { DeskSubmission } from '@/types/assessments/assignments';

export function AssignmentMarking({
    row,
    assignment,
    close,
}: {
    row: DeskSubmission;
    assignment: string | null;
    close: () => void;
}) {
    const { notify } = useWorkspaceOverlays();
    const rubric = row.rubric ?? [];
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

    function save(release: boolean) {
        const selections = rubric.map((criterion) => ({
            criterion: criterion.id,
            level: levels[criterion.id] ?? '',
        }));

        router.post(
            row.mark,
            {
                ...(rubric.length ? { selections } : { points }),
                feedback,
                release: release ? 1 : 0,
                reason: release ? 'Mark returned to student.' : 'Draft mark saved.',
            },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    notify('Mark recorded.');
                    close();
                },
                onError: (failures) => {
                    setErrors(failures);
                    notify('Check the mark before saving.');
                },
            },
        );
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
                <>
                    <Button
                        type="button"
                        variant="outline"
                        disabled={busy}
                        onClick={() => save(false)}
                    >
                        Save draft
                    </Button>
                    <Button type="button" disabled={busy} onClick={() => save(true)}>
                        Return to student
                    </Button>
                </>
            }
        >
            <FormFeedback errors={errors}>
                <div className="flex flex-wrap gap-2">
                    <Badge tone={row.late ? 'amber' : 'emerald'}>{row.late ? 'Late' : 'On time'}</Badge>
                    <Badge tone="slate">
                        Attempt {row.attempt} of {row.attempts}
                    </Badge>
                    {row.receipt && <Badge tone="slate">Receipt issued</Badge>}
                </div>
                <SubmittedWorkCard row={row} />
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
                    <textarea
                        className="input h-28 w-full resize-none"
                        placeholder="Written feedback returned to the student"
                        value={feedback}
                        onChange={(event) => setFeedback(event.target.value)}
                    />
                </Card>
            </FormFeedback>
        </Drawer>
    );
}
