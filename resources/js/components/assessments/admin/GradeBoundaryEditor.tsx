import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { PolicyBoundaries } from '@/components/assessments/grading/PolicyBoundaries';
import type { PolicyBoundary } from '@/components/assessments/grading/policyDefaults';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import type { GradeBoundaryRow } from '@/components/assessments/admin/GradeBoundariesPanel';

type Props = {
    set: string;
    boundaries: GradeBoundaryRow[];
    endpoint: string;
    done: () => void;
};

function boundaryErrors(errors: Record<string, string>): string[] {
    return Object.entries(errors)
        .filter(([key]) => key.startsWith('boundaries') || key === 'set')
        .map(([, message]) => message);
}

/** Drafts the selected set's scale and saves it as a new version. */
export function GradeBoundaryEditor({ set, boundaries, endpoint, done }: Props) {
    const page = usePage();
    const [drafts, setDrafts] = useState<PolicyBoundary[]>(() =>
        boundaries.map((row) => ({
            clientKey: crypto.randomUUID(),
            minimum: row.minimum,
            grade: row.grade,
            points: row.points,
        })),
    );
    const [saving, setSaving] = useState(false);
    const errors = boundaryErrors(page.props.errors as Record<string, string>);

    function save() {
        if (saving) {
            return;
        }

        setSaving(true);
        router.put(
            endpoint,
            {
                set,
                boundaries: drafts.map((row) => ({
                    minimum: row.minimum,
                    grade: row.grade,
                    points: row.points ?? '',
                })),
            },
            {
                preserveScroll: true,
                onFinish: () => {
                    setSaving(false);
                },
                onSuccess: () => {
                    done();
                },
            },
        );
    }

    return (
        <div className="grid gap-4">
            {errors.length > 0 && (
                <Note role="alert" tone="amber">
                    <span className="block font-medium">The grade boundaries were not saved.</span>
                    {errors.map((error) => (
                        <span className="block" key={error}>
                            {error}
                        </span>
                    ))}
                </Note>
            )}
            <PolicyBoundaries boundaries={drafts} change={setDrafts} showPoints />
            <div className="flex flex-wrap items-center gap-2">
                <Action
                    icon="save"
                    variant="primary"
                    disabled={saving}
                    onClick={save}
                >
                    {saving ? 'Saving…' : 'Save boundaries'}
                </Action>
                <Action variant="ghost" disabled={saving} onClick={done}>
                    Cancel
                </Action>
            </div>
        </div>
    );
}
