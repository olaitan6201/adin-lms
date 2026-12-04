import { useState } from 'react';
import { router } from '@inertiajs/react';
import { GradebookSetupCard } from '@/components/lecturer/gradebook/GradebookSetupCard';
import {
    draftTotal,
    initialDrafts,
    setupPayload,
    setupProblems,
} from '@/components/lecturer/gradebook/gradebookSetupDraft';
import type { SetupDraft } from '@/components/lecturer/gradebook/gradebookSetupDraft';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { toast } from '@/components/ui/feedback/Toaster';
import { Card } from '@/components/ui/layout/Card';
import { ConfirmDialog } from '@/components/ui/overlays/ConfirmDialog';
import type { LecturerGradebookSetup } from '@/types/lecturer/gradebook';

type Props = {
    setup: LecturerGradebookSetup;
    activate: string;
};

const SUBTITLE = 'Enable the components assessed in this course and set the percentage each contributes. The enabled percentages must total 100%; the A–F scale is set by an authorised officer.';
const RUBRIC_NOTE = 'Every item on this gradebook is marked with a single score, so no criterion-level descriptors are recorded.';

const BOUNDARY_TONES: Record<string, string> = {
    A: 'emerald',
    B: 'sky',
    C: 'slate',
    D: 'amber',
    E: 'amber',
    F: 'rose',
};

function formatTotal(total: number): string {
    return Number.isInteger(total) ? String(total) : total.toFixed(2);
}

/** The lecturer's starting point: enable components, split the 100% and lock the result on confirmation. */
export function GradebookSetupPanel({ setup, activate }: Props) {
    const [drafts, setDrafts] = useState(() => initialDrafts(setup.components));
    const [confirming, setConfirming] = useState(false);
    const [processing, setProcessing] = useState(false);
    const problems = setupProblems(drafts);
    const total = draftTotal(drafts);

    function change(key: string, next: SetupDraft) {
        setDrafts((current) => ({ ...current, [key]: next }));
    }

    function save() {
        if (problems.length > 0 || processing) {
            return;
        }

        router.post(activate, setupPayload(setup.components, drafts), {
            preserveScroll: true,
            onStart: () => {
                setProcessing(true);
            },
            onFinish: () => {
                setProcessing(false);
            },
            onSuccess: () => {
                setConfirming(false);
            },
            onError: (errors) => {
                toast(Object.values(errors)[0] ?? 'The gradebook could not be set.', 'rose');
            },
        });
    }

    return (
        <div className="grid gap-5">
            <Card
                title="Assessment weights and grading policy"
                subtitle={SUBTITLE}
                actions={
                    <>
                        <Badge tone={Math.abs(total - 100) < 1e-9 ? 'emerald' : 'rose'}>
                            {`Total ${formatTotal(total)}%`}
                        </Badge>
                        <Action
                            icon="save"
                            variant="primary"
                            size="sm"
                            disabled={problems.length > 0 || processing}
                            onClick={() => {
                                setConfirming(true);
                            }}
                        >
                            {processing ? 'Saving…' : 'Save gradebook'}
                        </Action>
                    </>
                }
            >
                <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                    {setup.components.map((component) => (
                        <GradebookSetupCard
                            key={component.key}
                            component={component}
                            draft={drafts[component.key]}
                            change={(next) => {
                                change(component.key, next);
                            }}
                        />
                    ))}
                </div>
                {problems.length > 0 && (
                    <p role="status" aria-live="polite" className="mt-4 text-[12.5px] text-rose-700">
                        {problems[0]}
                    </p>
                )}
                <p className="mt-4 text-[11.5px] text-ink-400">
                    Rounding half up · the A–F scale is read from the examination officer&apos;s policy
                </p>
            </Card>
            <div className="grid grid-cols-1 gap-4 lg:grid-cols-2">
                <Card title="Grade boundaries">
                    <div className="space-y-2">
                        {setup.boundaries.map((boundary) => (
                            <div key={boundary.grade} className="flex items-center justify-between gap-3 py-1.5">
                                <span className="flex items-center gap-2">
                                    <Badge tone={BOUNDARY_TONES[boundary.grade] ?? 'slate'}>{boundary.grade}</Badge>
                                    <span className="text-[13px] text-ink-600">{boundary.range}</span>
                                </span>
                                <span className="tnum text-[13px] font-medium text-ink-700">
                                    {`${boundary.points} point(s)`}
                                </span>
                            </div>
                        ))}
                    </div>
                </Card>
                <Card
                    title="Rubric"
                    subtitle="Criterion level descriptors used for subjective marking"
                    bodyClassName="p-0"
                >
                    <p className="px-5 py-4 text-[13px] text-ink-500">{RUBRIC_NOTE}</p>
                </Card>
            </div>
            {confirming && (
                <ConfirmDialog
                    title="Set gradebook?"
                    message="Saving locks the component percentages and assignment titles for this course. They cannot be changed later; any correction goes through the examination officer's approved version."
                    confirmLabel={processing ? 'Saving…' : 'Set gradebook'}
                    onConfirm={save}
                    close={() => {
                        if (!processing) {
                            setConfirming(false);
                        }
                    }}
                />
            )}
        </div>
    );
}
