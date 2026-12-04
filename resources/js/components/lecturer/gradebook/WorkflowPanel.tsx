import { Card } from '@/components/ui/layout/Card';
import type { LecturerGradebookStage } from '@/types/lecturer/gradebook';

type Props = {
    counts: Record<LecturerGradebookStage, number>;
    active: LecturerGradebookStage | '';
    choose: (stage: LecturerGradebookStage) => void;
};

const STAGES: { stage: LecturerGradebookStage; label: string; hint: string; dot: string }[] = [
    { stage: 'awaiting', label: 'Awaiting result', hint: 'Marks not fully entered yet', dot: 'bg-ink-200' },
    { stage: 'entered', label: 'Entered', hint: 'Scores recorded by the lecturer', dot: 'bg-ink-300' },
    { stage: 'moderation', label: 'In moderation', hint: 'Second marker reviewing', dot: 'bg-amber-500' },
    { stage: 'approved', label: 'Approved', hint: 'Signed off by the officer', dot: 'bg-sky-500' },
    { stage: 'published', label: 'Published', hint: 'Visible to students', dot: 'bg-brand-500' },
];

function RuleList({ title, rules }: { title: string; rules: string[] }) {
    return (
        <div className="rounded-xl border border-ink-100 p-4">
            <p className="text-[13px] font-semibold text-ink-800">{title}</p>
            <ul className="mt-2 space-y-1.5">
                {rules.map((rule) => (
                    <li key={rule} className="text-[13px] text-ink-600">
                        {rule}
                    </li>
                ))}
            </ul>
        </div>
    );
}

/** The prototype's result workflow: each stage filters the score sheet, and the rules are the recorded policy copy. */
export function WorkflowPanel({ counts, active, choose }: Props) {
    return (
        <div className="space-y-5">
            <Card
                title="Result workflow"
                subtitle="A score becomes a released result only after moderation and approval"
            >
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-5">
                    {STAGES.map(({ stage, label, hint, dot }) => {
                        const selected = active === stage;

                        return (
                            <button
                                key={stage}
                                type="button"
                                aria-pressed={selected}
                                onClick={() => {
                                    choose(stage);
                                }}
                                className={`rounded-xl border p-3.5 text-left transition-all hover:-translate-y-0.5 hover:shadow-soft ${
                                    selected ? 'border-brand-500 bg-brand-50/70' : 'border-ink-100 bg-white'
                                }`}
                            >
                                <div className="flex items-center justify-between gap-2">
                                    <span className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                                        {label}
                                    </span>
                                    <span className={`h-2 w-2 rounded-full ${dot}`} />
                                </div>
                                <p className="mt-2 text-2xl font-semibold tracking-[-0.02em] text-ink-900 tnum">
                                    {counts[stage]}
                                </p>
                                <p className="mt-1 text-[11.5px] leading-relaxed text-ink-500">{hint}</p>
                            </button>
                        );
                    })}
                </div>
            </Card>
            <Card title="Moderation rules">
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    <RuleList
                        title="Automatic flags"
                        rules={[
                            'Score differs from the section mean by more than 15 points',
                            'Total changed by more than 10 points after entry',
                            'Continuous assessment total exceeds the configured weight',
                        ]}
                    />
                    <RuleList
                        title="Release controls"
                        rules={[
                            'Only an authorised officer can publish a result',
                            'Publishing locks the sheet and notifies candidates',
                            'A change after publication requires a new approved version',
                        ]}
                    />
                </div>
            </Card>
        </div>
    );
}
