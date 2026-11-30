import { Records, Progress, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import {
    modeLabels,
    stateLabels,
    stateTones,
    type DeliveryOffering,
    type DeliveryState,
} from '@/types/registry/delivery';

export function OfferingList({
    offerings,
    filter,
    total,
    setTab,
    manage,
    unpublish,
    intake,
}: {
    offerings: DeliveryOffering[];
    filter: DeliveryState | '';
    total: number;
    setTab: (tab: number) => void;
    manage: (offering: DeliveryOffering) => void;
    unpublish: (offering: DeliveryOffering) => void;
    intake: () => void;
}) {
    const visible = offerings.filter((offering) => filter === '' || offering.state === filter);

    return (
        <Records
            tableClass="[&_th:last-child]:w-[150px] [&_td:last-child]:text-right"
            title="Course offerings"
            subtitle="Prepared structure, allocated instructors, consumed roster and publication state"
            rowKeys={visible.map((offering) => offering.id)}
            actions={
                <>
                    {status(`${total} offerings`, 'emerald')}
                    <Action
                        size="sm"
                        icon="users"
                        onClick={() => setTab(1)}
                    >
                        View roster
                    </Action>
                    <Action
                        size="sm"
                        icon="upload"
                        onClick={() => setTab(2)}
                    >
                        Import roster
                    </Action>
                    <Action
                        size="sm"
                        icon="plus"
                        variant="primary"
                        onClick={intake}
                    >
                        New offering
                    </Action>
                </>
            }
            columns={['Course', 'Term', 'Mode', 'Instructors', 'Students', 'Completion', 'State', '']}
            rows={visible.map((offering) => [
                <div key="offering" className="min-w-0">
                    <p className="truncate font-medium text-ink-800">
                        {offering.title ?? 'Offering without curriculum entry'}
                    </p>
                    <p className="truncate font-mono text-[11px] text-ink-400">
                        {offering.code ?? offering.external ?? 'No course record'}
                    </p>
                </div>,
                <span key="term" className="text-[13px] text-ink-600">
                    {offering.term ?? 'No term set'}
                </span>,
                offering.mode ? status(modeLabels[offering.mode] ?? offering.mode) : <span className="text-[12px] text-ink-400">-</span>,
                <span key="instructors" className="text-[13px] text-ink-600">
                    {offering.instructors.join(', ') || 'Unassigned'}
                </span>,
                <span key="students" className="text-[13px] tnum">
                    {offering.students}
                </span>,
                offering.completion === null ? (
                    <span key="completion" className="text-[12px] text-ink-400">-</span>
                ) : (
                    <Progress key="completion" n={offering.completion} />
                ),
                status(stateLabels[offering.state], stateTones[offering.state]),
                <div key="actions" className="flex justify-end gap-1.5">
                    <Action size="sm" onClick={() => manage(offering)}>
                        Manage
                    </Action>
                    {offering.state === 'published' && (
                        <Action size="sm" onClick={() => unpublish(offering)}>
                            Unpublish
                        </Action>
                    )}
                </div>,
            ])}
        />
    );
}
