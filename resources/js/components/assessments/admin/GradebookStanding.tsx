import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { gradebookStageLabels } from '@/types/assessments/gradebookDesk';
import type { GradebookCounts, GradebookStage } from '@/types/assessments/gradebookDesk';

const stages: { stage: GradebookStage; detail: string }[] = [
    { stage: 'uncomputed', detail: 'No result computed for the student yet.' },
    { stage: 'computed', detail: 'Marks recorded, waiting for moderation.' },
    { stage: 'correction_requested', detail: 'Returned to the marker with a reason.' },
    { stage: 'approved', detail: 'Signed off, not yet released.' },
    { stage: 'published', detail: 'Visible to the student on their sheet.' },
];

type Props = {
    counts: GradebookCounts;
    active: GradebookStage | '';
    choose: (stage: GradebookStage) => void;
};

export function GradebookStanding({ counts, active, choose }: Props) {
    return (
        <Card
            title="Result workflow"
            subtitle="A score becomes a released result only after moderation and approval"
            actions={
                <Badge tone="slate">
                    {`${counts.learners} registered ${counts.learners === 1 ? 'student' : 'students'}`}
                </Badge>
            }
        >
            <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-5">
                {stages.map(({ stage, detail }) => {
                    const selected = active === stage;

                    return (
                        <button
                            key={stage}
                            type="button"
                            aria-pressed={selected}
                            onClick={() => choose(stage)}
                            className={`rounded-xl border p-3 text-left transition ${
                                selected
                                    ? 'border-brand-500 bg-brand-50/70'
                                    : 'border-ink-200 bg-white hover:border-brand-300'
                            }`}
                        >
                            <span className="flex items-baseline justify-between gap-2">
                                <span className="text-[13px] font-semibold text-ink-800">
                                    {gradebookStageLabels[stage]}
                                </span>
                                <span className="tnum text-lg font-semibold text-ink-900">
                                    {counts[stage]}
                                </span>
                            </span>
                            <span className="mt-1 block text-xs leading-snug text-ink-500">{detail}</span>
                        </button>
                    );
                })}
            </div>
        </Card>
    );
}
