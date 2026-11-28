import { router } from '@inertiajs/react';
import { useState, type FormEvent } from 'react';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { NativeSelect } from '@/components/ui/native-select';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Drawer } from '../Drawer';
import { Note } from '@/components/ui/feedback/Note';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { DeskSubmission } from '@/types/assessments/assignments';

type Choice = { level: string; feedback: string };

export function AssignmentMarking({ row, close }: { row: DeskSubmission; close: () => void }) {
    const { notify } = useWorkspaceOverlays();
    const rubric = row.rubric ?? [];
    const [points, setPoints] = useState('');
    const [reason, setReason] = useState('');
    const [feedback, setFeedback] = useState('');
    const [release, setRelease] = useState(false);
    const [choices, setChoices] = useState<Record<string, Choice>>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [busy, setBusy] = useState(false);
    const complete = rubric.length
        ? rubric.every((criterion) => choices[criterion.id]?.level)
        : points.trim() !== '';
    const disabled = busy || !complete || reason.trim() === '';

    function choose(criterion: string, level: string) {
        setChoices((current) => ({
            ...current,
            [criterion]: { level, feedback: current[criterion]?.feedback ?? '' },
        }));
    }

    function write(criterion: string, feedback: string) {
        setChoices((current) => ({
            ...current,
            [criterion]: { level: current[criterion]?.level ?? '', feedback },
        }));
    }

    function submit(event: FormEvent) {
        event.preventDefault();
        const selections = rubric.map((criterion) => ({
            criterion: criterion.id,
            level: choices[criterion.id]?.level ?? '',
            feedback: choices[criterion.id]?.feedback || null,
        }));

        router.post(
            row.mark,
            {
                ...(rubric.length ? { selections } : { points }),
                reason,
                feedback,
                release: release ? 1 : 0,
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
            subtitle={`${row.matric} · ${row.file ?? 'No script attached'}${row.size ? ` · ${row.size}` : ''}`}
            close={close}
        >
            <form className="space-y-4" onSubmit={submit}>
                <FormFeedback errors={errors}>
                    {rubric.length === 0 && (
                        <Label className="grid min-w-0 gap-2 leading-normal">
                            Points (out of {row.maximum})
                            <Input
                                type="text"
                                inputMode="decimal"
                                value={points}
                                onChange={(event) => setPoints(event.target.value)}
                                required
                            />
                        </Label>
                    )}
                    {rubric.map((criterion) => (
                        <fieldset
                            key={criterion.id}
                            className="grid min-w-0 gap-2 rounded-lg border p-4"
                        >
                            <legend className="px-1 text-sm font-semibold">{criterion.title}</legend>
                            <NativeSelect
                                className="w-full"
                                value={choices[criterion.id]?.level ?? ''}
                                onChange={(event) => choose(criterion.id, event.target.value)}
                                required
                            >
                                <option value="">Choose a level</option>
                                {criterion.levels.map((level) => (
                                    <option key={level.id} value={level.id}>
                                        {level.label} · {level.points}
                                    </option>
                                ))}
                            </NativeSelect>
                            <Input
                                aria-label={`${criterion.title} feedback`}
                                placeholder="Criterion feedback"
                                value={choices[criterion.id]?.feedback ?? ''}
                                onChange={(event) => write(criterion.id, event.target.value)}
                            />
                        </fieldset>
                    ))}
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Written feedback
                        <Input value={feedback} onChange={(event) => setFeedback(event.target.value)} />
                    </Label>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Reason for this mark
                        <Input
                            value={reason}
                            onChange={(event) => setReason(event.target.value)}
                            required
                        />
                    </Label>
                    <Label className="flex items-center gap-3 leading-normal">
                        <input
                            type="checkbox"
                            checked={release}
                            onChange={(event) => setRelease(event.target.checked)}
                        />
                        Release the mark to the student
                    </Label>
                </FormFeedback>
                <Note amber>
                    Each mark is appended as a revision with its reason and author. Released marks are visible to
                    the student; later changes need their own reason.
                </Note>
                <div className="flex justify-end gap-2">
                    <Button type="button" variant="outline" onClick={close}>
                        Cancel
                    </Button>
                    <Button type="submit" disabled={disabled}>
                        {busy ? 'Saving…' : 'Save mark'}
                    </Button>
                </div>
            </form>
        </Drawer>
    );
}