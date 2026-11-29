import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Register, exportRecords, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import type { DeliveryDeskData, DeliveryOffering, DeliveryState } from '@/types/registry/delivery';
import { DeliveryPipeline } from './DeliveryPipeline';
import { OfferingList } from './OfferingList';
import { OfferingSettings } from './OfferingSettings';
import { RosterIngestion } from './RosterIngestion';

export function DeliveryRegister({ pipeline, offerings, total, roster, routes }: DeliveryDeskData) {
    const desk = useDesk();
    const [tab, setTab] = useState(roster === null ? 0 : 1);
    const [filter, setFilter] = useState<DeliveryState | ''>('');

    function report() {
        exportRecords('delivery-report', offerings);
    }

    function manage(offering: DeliveryOffering) {
        desk.show({
            title: offering.title ?? offering.external ?? 'Offering',
            subtitle: `${offering.term ?? 'No term set'} · ${offering.section ? `Section ${offering.section}` : 'No section'}`,
            body: (
                <OfferingSettings
                    offering={offering}
                    unpublish={unpublish}
                />
            ),
        });
    }

    function unpublish(offering: DeliveryOffering) {
        const label = offering.code ?? offering.external ?? 'Offering';

        desk.show({
            title: 'Unpublish this offering',
            confirm: true,
            submit: 'Unpublish offering',
            body: (
                <p className="text-[13px] leading-relaxed text-ink-600">
                    {`Unpublishing ${label} withdraws the course from students who are not yet enrolled. Existing `
                        + 'enrolments, submissions and results are kept, and the lifecycle revalidates the change.'}
                </p>
            ),
            message: `${label} was unpublished. Enrolled records are unchanged.`,
            save: () => router.post(offering.unpublish, {}, { preserveScroll: true }),
        });
    }

    return (
        <Register
            eyebrow="Course delivery"
            title="Course delivery"
            description="Offerings move from prepared structure to published learning space, with rosters consumed from the institutional feed."
            actions={
                <Action
                    icon="chart"
                    onClick={report}
                >
                    Delivery report
                </Action>
            }
            tabs={[['Offerings', total], ['Roster']]}
            active={tab}
            select={setTab}
            overlay={desk.overlay}
        >
            {tab === 0 && (
                <>
                    <DeliveryPipeline
                        pipeline={pipeline}
                        filter={filter}
                        setFilter={setFilter}
                    />
                    <OfferingList
                        offerings={offerings}
                        filter={filter}
                        total={total}
                        setTab={setTab}
                        manage={manage}
                        unpublish={unpublish}
                    />
                </>
            )}
            {tab === 1 && (
                <RosterIngestion
                    routes={routes}
                    roster={roster}
                />
            )}
        </Register>
    );
}
