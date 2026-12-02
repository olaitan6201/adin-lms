import { useState } from 'react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import type { DeliveryOffering } from '@/types/registry/delivery';
import { DeliveryPipeline } from './DeliveryPipeline';
import { DeliveryReceipt } from './DeliveryReceipt';
import { OfferingIntakeForm } from './OfferingIntakeForm';
import { OfferingList } from './OfferingList';
import { OfferingSettings } from './OfferingSettings';
import { confirmPublication, type PublicationAction } from './OfferingPublication';
import { RosterFeedForm } from './RosterFeedForm';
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

    function importFeed() {
        desk.show({
            title: 'Import roster',
            subtitle: 'Reconcile one offering against the registrar enrolment feed',
            body: (
                <RosterFeedForm
                    routes={urls}
                    template={transfer.template}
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
                    decide={decide}
                />
            ),
            // The allocation card owns its own Inertia form, so the footer submits it by id
            // instead of wrapping the drawer body in a second form.
            submit: 'Save offering',
            form: 'offering-allocation',
        });
    }

    /** Neither direction is sent from the table: the operator confirms it in a modal the server answers. */
    function decide(offering: DeliveryOffering, action: PublicationAction) {
        confirmPublication(desk, offering, action);
    }

    return (
        <Register
            eyebrow="Course delivery"
            title="Course delivery"
            description="Offerings move from approved structure to published learning space, with rosters consumed from the institutional feed."
            actions={
                <Action
                    icon="plus"
                    variant="primary"
                    onClick={intake}
                >
                    New offering
                </Action>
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
                        decide={decide}
                        intake={intake}
                        importFeed={importFeed}
                        exportUrl={transfer.export}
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
