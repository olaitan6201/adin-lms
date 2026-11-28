import { Card } from '@/components/ui/layout/Card';
import type { GradeRow } from '@/types/assessments/gradebook';

export const stages = [
    ['entered', 'Entered', 'Scores recorded by the lecturer'],
    ['moderation', 'In moderation', 'Second marker reviewing'],
    ['approved', 'Approved', 'Signed off by the officer'],
    ['published', 'Published', 'Visible to students'],
];

const stageTones: Record<string, string> = {
    entered: 'bg-ink-300',
    moderation: 'bg-amber-500',
    approved: 'bg-sky-500',
    published: 'bg-brand-500',
};

export function Moderation({ rows, filter }: {
    rows: GradeRow[];
    filter: (value: string) => void;
}) {
    return (
        <div className="space-y-5">
            <Card
                title="Result workflow"
                subtitle="A score becomes a released result only after moderation and approval"
            >
                <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                    {stages.map(([id, label, hint]) => (
                        <button
                            key={id}
                            type="button"
                            className="rounded-xl border border-ink-100 p-3.5 text-left transition-all hover:-translate-y-0.5 hover:shadow-soft"
                            onClick={() => filter(id)}
                        >
                            <span className="flex items-center justify-between gap-2">
                                <span className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                                    {label}
                                </span>
                                <span className={`size-2 rounded-full ${stageTones[id]}`} />
                            </span>
                            <span className="mt-2 block text-2xl font-semibold tracking-[-0.02em] text-ink-900 tnum">
                                {rows.filter((row) => row.state === id).length}
                            </span>
                            <span className="mt-1 block text-[11.5px] leading-relaxed text-ink-500">{hint}</span>
                        </button>
                    ))}
                </div>
            </Card>
            <Card title="Moderation rules">
                <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                    <div className="rounded-xl border border-ink-100 p-4">
                        <p className="text-[13px] font-semibold text-ink-800">Automatic flags</p>
                        <ul className="mt-2 space-y-1.5">
                            <li className="text-[13px] text-ink-600">
                                Score differs from the section mean by more than 15 points
                            </li>
                            <li className="text-[13px] text-ink-600">
                                Total changed by more than 10 points after entry
                            </li>
                            <li className="text-[13px] text-ink-600">
                                Continuous assessment total exceeds the configured weight
                            </li>
                        </ul>
                    </div>
                    <div className="rounded-xl border border-ink-100 p-4">
                        <p className="text-[13px] font-semibold text-ink-800">Release controls</p>
                        <ul className="mt-2 space-y-1.5">
                            <li className="text-[13px] text-ink-600">
                                Only an authorised officer can publish a result
                            </li>
                            <li className="text-[13px] text-ink-600">
                                Publishing locks the sheet and notifies candidates
                            </li>
                            <li className="text-[13px] text-ink-600">
                                A change after publication requires a new approved version
                            </li>
                        </ul>
                    </div>
                </div>
            </Card>
        </div>
    );
}