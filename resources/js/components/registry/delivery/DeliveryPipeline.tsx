import { Card } from '@/components/ui/layout/Card';
import { stateHints, stateLabels, type DeliveryState, type PipelineStage } from '@/types/registry/delivery';

const dotTones: Record<DeliveryState, string> = {
    draft: 'bg-ink-300',
    published: 'bg-brand-500',
    unpublished: 'bg-amber-500',
    archived: 'bg-sky-500',
};

export function DeliveryPipeline({
    pipeline,
    filter,
    setFilter,
}: {
    pipeline: PipelineStage[];
    filter: DeliveryState | '';
    setFilter: (state: DeliveryState | '') => void;
}) {
    return (
        <Card
            title="Delivery pipeline"
            subtitle="Where offerings sit between preparation and closure, counted from the register"
        >
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                {pipeline.map((stage) => (
                    <button
                        type="button"
                        key={stage.state}
                        aria-pressed={filter === stage.state}
                        className="rounded-xl border border-ink-100 p-3.5 text-left transition-all hover:-translate-y-0.5 hover:shadow-soft"
                        onClick={() => setFilter(filter === stage.state ? '' : stage.state)}
                    >
                        <span className="flex items-center justify-between gap-2">
                            <strong className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                                {stateLabels[stage.state]}
                            </strong>
                            <span className={`size-2 rounded-full ${dotTones[stage.state]}`} />
                        </span>
                        <p className="mt-2 text-2xl font-semibold tracking-[-0.02em] text-ink-900 tnum">
                            {stage.offerings}
                        </p>
                        <p className="mt-1 text-[11.5px] leading-relaxed text-ink-500">{stateHints[stage.state]}</p>
                    </button>
                ))}
            </div>
        </Card>
    );
}
