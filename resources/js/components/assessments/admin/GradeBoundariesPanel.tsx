import { useState } from 'react';
import { router } from '@inertiajs/react';
import { GradeBoundaryEditor } from '@/components/assessments/admin/GradeBoundaryEditor';
import {
    GradeCohortOverrides,
    type GradeCohortRow,
} from '@/components/assessments/admin/GradeCohortOverrides';
import { GradeBandList } from '@/components/assessments/grading/GradeBandList';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { Label } from '@/components/ui/label';
import { Card } from '@/components/ui/layout/Card';

export type GradeBoundarySession = {
    id: string;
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

export type { GradeCohortRow };

type Props = {
    sessions: GradeBoundarySession[];
    selected: string | null;
    cohorts: GradeCohortRow[];
    selectedCohort: { id: string; code: string; label: string } | null;
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    scope: 'set' | 'cohort';
    endpoint: string;
    receipt: string | null;
};

const SUBTITLE =
    'The A–F scale each admission set is graded on. Every entry cohort in the set inherits it; a cohort only gets its own scale when it is deliberately graded differently.';

/** Reads a set's scale, edits it, and configures an entry cohort's override where one is needed. */
export function GradeBoundariesPanel({
    sessions,
    selected,
    cohorts,
    selectedCohort,
    boundaries,
    bands,
    version,
    scope,
    endpoint,
    receipt,
}: Props) {
    const [editing, setEditing] = useState(false);

    function go(query: Record<string, string>) {
        setEditing(false);
        router.get(endpoint, query, {
            preserveScroll: true,
            preserveState: false,
        });
    }

    function chooseSession(next: string) {
        if (next !== selected) {
            go({ session: next });
        }
    }

    function removeOverride() {
        if (selected === null || selectedCohort === null) {
            return;
        }

        router.put(
            endpoint,
            { session: selected, cohort: selectedCohort.id, action: 'remove-override' },
            { preserveScroll: true },
        );
    }

    if (sessions.length === 0) {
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
                        chooseSession(event.target.value);
                    }}
                >
                    {sessions.map((session) => (
                        <NativeSelectOption key={session.id} value={session.id}>
                            {session.label}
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
            {selectedCohort !== null && (
                <Note className="mb-3" tone={scope === 'cohort' ? 'amber' : 'sky'}>
                    <span className="block font-medium">
                        {selectedCohort.code} · {selectedCohort.label}
                    </span>
                    {scope === 'cohort'
                        ? 'This cohort is graded on its own scale. Saving replaces its override.'
                        : 'This cohort currently follows the set scale. Saving gives it its own scale.'}
                </Note>
            )}
            {!editing ? (
                <GradeBandList bands={bands} />
            ) : (
                selected !== null && (
                    <GradeBoundaryEditor
                        key={selectedCohort?.id ?? selected}
                        session={selected}
                        cohort={selectedCohort?.id ?? null}
                        boundaries={boundaries}
                        endpoint={endpoint}
                        done={() => {
                            setEditing(false);
                        }}
                    />
                )
            )}
            <div className="mt-5 border-t border-ink-100 pt-4">
                <div className="mb-3 flex flex-wrap items-center justify-between gap-2">
                    <p className="text-[13px] font-semibold text-ink-800">Entry cohorts</p>
                    {selectedCohort !== null && scope === 'cohort' && !editing && (
                        <Action size="sm" variant="ghost" onClick={removeOverride}>
                            Remove override
                        </Action>
                    )}
                </div>
                <GradeCohortOverrides
                    cohorts={cohorts}
                    selectedCohortId={selectedCohort?.id ?? null}
                    sessionId={selected ?? ''}
                    editing={editing}
                    endpoint={endpoint}
                />
            </div>
            <p className="mt-4 text-[12px] leading-relaxed text-ink-500">
                Every boundary is a percentage cutoff; the scale must start at zero. Saving creates a new version;
                gradebooks keep the version they were activated with.
            </p>
        </Card>
    );
}
