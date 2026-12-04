import { useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { PolicyBoundaries } from '@/components/assessments/grading/PolicyBoundaries';
import type { PolicyBoundary } from '@/components/assessments/grading/policyDefaults';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';

export type GradeBoundaryRow = {
    minimum: string;
    grade: string;
    points: string;
};

export type GradeBandRow = {
    grade: string;
    range: string;
    points: string;
};

type Props = {
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    endpoint: string;
    receipt: string | null;
};

const SUBTITLE =
    'The institution A–F scale every gradebook activation applies. The examination officer sets each cutoff here; lecturers only enable components and set percentages.';

const TONES: Record<string, string> = {
    A: 'emerald',
    B: 'sky',
    C: 'slate',
    D: 'amber',
    E: 'amber',
    F: 'rose',
};

function boundaryErrors(errors: Record<string, string>): string[] {
    return Object.entries(errors)
        .filter(([key]) => key.startsWith('boundaries'))
        .map(([, message]) => message);
}

/** Reads the officer's scale and edits it; the committed bands are what a new gradebook receives. */
export function GradeBoundariesPanel({ boundaries, bands, version, endpoint, receipt }: Props) {
    const page = usePage();
    const [drafts, setDrafts] = useState<PolicyBoundary[] | null>(null);
    const [saving, setSaving] = useState(false);
    const errors = boundaryErrors(page.props.errors as Record<string, string>);

    function edit() {
        setDrafts(
            boundaries.map((row) => ({
                clientKey: crypto.randomUUID(),
                minimum: row.minimum,
                grade: row.grade,
                points: row.points,
            })),
        );
    }

    function cancel() {
        setDrafts(null);
    }

    function save() {
        if (drafts === null || saving) {
            return;
        }

        setSaving(true);
        router.put(
            endpoint,
            {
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
                    setDrafts(null);
                },
            },
        );
    }

    return (
        <Card
            title="A–F grade boundaries"
            subtitle={SUBTITLE}
            actions={
                <>
                    {version !== null && <Badge>Version {version}</Badge>}
                    {drafts === null && (
                        <Action
                            aria-expanded={false}
                            icon="settings"
                            size="sm"
                            variant="outline"
                            onClick={edit}
                        >
                            Edit boundaries
                        </Action>
                    )}
                </>
            }
        >
            {receipt !== null && (
                <p role="status" className="mb-3 rounded-lg bg-brand-50 px-3 py-2 text-[13px] text-brand-800">
                    {receipt}
                </p>
            )}
            {errors.length > 0 && (
                <Note className="mb-3" role="alert" tone="amber">
                    <span className="block font-medium">The grade boundaries were not saved.</span>
                    {errors.map((error) => (
                        <span className="block" key={error}>
                            {error}
                        </span>
                    ))}
                </Note>
            )}
            {drafts === null ? (
                <div className="space-y-2">
                    {bands.map((band) => (
                        <div key={band.grade} className="flex items-center justify-between gap-3 py-1.5">
                            <span className="flex items-center gap-2">
                                <Badge tone={TONES[band.grade] ?? 'slate'}>{band.grade}</Badge>
                                <span className="text-[13px] text-ink-600">{band.range}</span>
                            </span>
                            <span className="tnum text-[13px] font-medium text-ink-700">
                                {`${band.points} point(s)`}
                            </span>
                        </div>
                    ))}
                </div>
            ) : (
                <div className="grid gap-4">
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
                        <Action variant="ghost" disabled={saving} onClick={cancel}>
                            Cancel
                        </Action>
                    </div>
                </div>
            )}
            <p className="mt-4 text-[12px] leading-relaxed text-ink-500">
                Every boundary is a percentage cutoff; the scale must start at zero. Saving creates a new
                version; gradebooks keep the version they were activated with.
            </p>
        </Card>
    );
}
