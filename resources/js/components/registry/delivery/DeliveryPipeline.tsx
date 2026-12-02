import { router } from '@inertiajs/react';
import { Card } from '@/components/ui/layout/Card';
import { stateHints, stateLabels, type DeliveryState, type PipelineStage } from '@/types/registry/delivery';

const dotTones: Record<DeliveryState, string> = {
    draft: 'bg-ink-300',
    published: 'bg-brand-500',
    unpublished: 'bg-amber-500',
    archived: 'bg-sky-500',
};

/** Props the desk reloads when a card narrows the register to its state. */
const filteredProps = ['pipeline', 'offerings', 'total', 'state', 'pagination', 'transfer'];

export function DeliveryPipeline({ pipeline }: { pipeline: PipelineStage[] }) {
    function apply(stage: PipelineStage) {
        router.visit(stage.href, {
            only: filteredProps,
            preserveScroll: true,
            preserveState: true,
        });
    }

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
                        aria-pressed={stage.active}
                        className="rounded-xl border border-ink-100 p-3.5 text-left transition-all hover:-translate-y-0.5 hover:shadow-soft"
                        onClick={() => apply(stage)}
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
