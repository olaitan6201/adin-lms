import { useState } from 'react';
import { router } from '@inertiajs/react';
import { GradeBoundaryEditor } from '@/components/assessments/admin/GradeBoundaryEditor';
import { GradeBandList } from '@/components/assessments/grading/GradeBandList';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Label } from '@/components/ui/label';
import { Card } from '@/components/ui/layout/Card';

export type GradeBoundarySet = {
    id: string;
    code: string;
    label: string;
};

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
    sets: GradeBoundarySet[];
    selected: string | null;
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    endpoint: string;
    receipt: string | null;
};

const SUBTITLE =
    'The A–F scale the selected admission set is graded on. Every gradebook activated for that set pins the version in force; lecturers only enable components and set percentages.';

/** Reads one admission set's scale and edits it; the committed bands are what its gradebooks receive. */
export function GradeBoundariesPanel({
    sets,
    selected,
    boundaries,
    bands,
    version,
    endpoint,
    receipt,
}: Props) {
    const [editing, setEditing] = useState(false);

    function choose(next: string) {
        if (next === selected) {
            return;
        }

        setEditing(false);
        router.get(
            endpoint,
            { set: next },
            {
                preserveScroll: true,
                preserveState: false,
            },
        );
    }

    if (sets.length === 0) {
        return (
            <Card title="A–F grade boundaries" subtitle={SUBTITLE}>
                <p className="text-[13px] text-ink-500">
                    No admission sets exist yet. Record an accepted official placement first; the set it names is
                    what the scale is saved against.
                </p>
            </Card>
        );
    }

    return (
        <Card
            title="A–F grade boundaries"
            subtitle={SUBTITLE}
            actions={
                <>
                    {version !== null && <Badge>Version {version}</Badge>}
                    {!editing && (
                        <Action
                            icon="settings"
                            size="sm"
                            variant="outline"
                            onClick={() => {
                                setEditing(true);
                            }}
                        >
                            Edit boundaries
                        </Action>
                    )}
                </>
            }
        >
            <Label className="mb-4 grid min-w-0 gap-2 leading-normal">
                Admission set
                <NativeSelect
                    value={selected ?? ''}
                    disabled={editing}
                    onChange={(event) => {
                        choose(event.target.value);
                    }}
                >
                    {sets.map((set) => (
                        <NativeSelectOption key={set.id} value={set.id}>
                            {`${set.code} · ${set.label}`}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </Label>
            {receipt !== null && (
                <p role="status" className="mb-3 rounded-lg bg-brand-50 px-3 py-2 text-[13px] text-brand-800">
                    {receipt}
                </p>
            )}
            {version === null && !editing && (
                <Note className="mb-3" tone="amber">
                    This set has no saved scale. Gradebooks for its learners cannot be set until one is saved.
                </Note>
            )}
            {!editing ? (
                <GradeBandList bands={bands} />
            ) : (
                selected !== null && (
                    <GradeBoundaryEditor
                        key={selected}
                        set={selected}
                        boundaries={boundaries}
                        endpoint={endpoint}
                        done={() => {
                            setEditing(false);
                        }}
                    />
                )
            )}
            <p className="mt-4 text-[12px] leading-relaxed text-ink-500">
                Every boundary is a percentage cutoff; the scale must start at zero. Saving creates a new
                version for this set; gradebooks keep the version they were activated with.
            </p>
        </Card>
    );
}
