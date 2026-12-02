import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Register, exportRecords, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import type { DeliveryOffering } from '@/types/registry/delivery';
import { DeliveryPipeline } from './DeliveryPipeline';
import { DeliveryReceipt } from './DeliveryReceipt';
import { DeliveryTransfer } from './DeliveryTransfer';
import { OfferingIntakeForm } from './OfferingIntakeForm';
import { OfferingList } from './OfferingList';
import { OfferingSettings } from './OfferingSettings';
import type { DeliveryIntakeData } from './intakeTypes';
import { copySourcesUrl, copyStructureUrl, intakeRoutes } from './intakeTypes';
import { RosterIngestion } from './RosterIngestion';

export function DeliveryRegister({
    pipeline,
    offerings,
    pagination,
    total,
    state,
    filters,
    roster,
    routes,
    choices,
    transfer,
    receipt = null,
}: DeliveryIntakeData) {
    const desk = useDesk();
    const urls = intakeRoutes(routes);
    const [tab, setTab] = useState(roster === null ? 0 : 1);

    function report() {
        exportRecords('delivery-report', offerings);
    }

    function intake() {
        desk.show({
            title: 'New offering',
            subtitle: 'Register a course offering by hand before the registrar feed first mentions it',
            body: (
                <OfferingIntakeForm
                    routes={urls}
                    choices={choices}
                    registered={desk.close}
                />
            ),
        });
    }

    function openTransfer() {
        desk.show({
            title: 'Import and export',
            subtitle: 'Take the offering register into a spreadsheet, or reconcile enrolments from a registrar feed',
            body: (
                <DeliveryTransfer
                    transfer={transfer}
                    routes={urls}
                    register={{ state, total, filters }}
                    imported={desk.close}
                />
            ),
            // The feed upload owns its Inertia form, so the footer submits it by id.
            submit: 'Import',
            form: 'roster-feed',
        });
    }

    function manage(offering: DeliveryOffering) {
        desk.show({
            title: offering.title ?? offering.external ?? 'Offering',
            subtitle: `${offering.term ?? 'No term set'} · ${offering.section ? `Section ${offering.section}` : 'No section'}`,
            body: (
                <OfferingSettings
                    offering={offering}
                    allocation={{ href: offering.allocation, lecturers: urls.lecturers }}
                    copy={{ href: copyStructureUrl(urls, offering.id), sources: copySourcesUrl(urls, offering.id) }}
                    unpublish={unpublish}
                />
            ),
            // The allocation card owns its own Inertia form, so the footer submits it by id
            // instead of wrapping the drawer body in a second form.
            submit: 'Save offering',
            form: 'offering-allocation',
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
                    {`Unpublishing ${label} hides the course from every student, including those already enrolled. `
                        + 'Existing enrolments, submissions and results are kept, and the lifecycle revalidates the change.'}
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
            description="Offerings move from approved structure to published learning space, with rosters consumed from the institutional feed."
            actions={
                <>
                    <Action
                        icon="chart"
                        onClick={report}
                    >
                        Delivery report
                    </Action>
                    <Action
                        icon="plus"
                        variant="primary"
                        onClick={intake}
                    >
                        New offering
                    </Action>
                </>
            }
            tabs={[['Offerings', total], ['Roster']]}
            active={tab}
            select={setTab}
            overlay={desk.overlay}
        >
            {receipt && <DeliveryReceipt text={receipt} />}
            {tab === 0 && (
                <>
                    <DeliveryPipeline pipeline={pipeline} />
                    <OfferingList
                        offerings={offerings}
                        pagination={pagination}
                        total={total}
                        state={state}
                        filters={filters}
                        choices={choices}
                        routes={urls}
                        offering={roster?.offering.id ?? null}
                        manage={manage}
                        unpublish={unpublish}
                        intake={intake}
                        transfer={openTransfer}
                    />
                </>
            )}
            {tab === 1 && (
                <RosterIngestion
                    routes={urls}
                    roster={roster}
                />
            )}
        </Register>
    );
}
