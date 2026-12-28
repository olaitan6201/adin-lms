import { router, usePage } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import type { DeliveryOffering } from '@/types/registry/delivery';
import { AllocationRequestQueue } from './AllocationRequestQueue';
import { DeliveryPipeline } from './DeliveryPipeline';
import { DeliveryReceipt } from './DeliveryReceipt';
import { OfferingIntakeForm } from './OfferingIntakeForm';
import { OfferingList } from './OfferingList';
import { OfferingSettings } from './OfferingSettings';
import { confirmPublication, type PublicationAction } from './OfferingPublication';
import { RosterFeedForm } from './RosterFeedForm';
import type { DeliveryIntakeData } from './intakeTypes';
import { copySourcesUrl, copyStructureUrl, intakeRoutes } from './intakeTypes';
import { OfferingRoster } from './OfferingRoster';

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
    allocationRequests,
    receipt = null,
}: DeliveryIntakeData) {
    const desk = useDesk();
    const urls = intakeRoutes(routes);
    const page = usePage();
    const openedIntake = useRef(false);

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

    // The overview's "New course offering" action lands here with ?intake=1.
    const openIntake = useRef(intake);

    useEffect(() => {
        if (openedIntake.current) {
            return;
        }

        const parameters = new URLSearchParams(new URL(page.url, window.location.origin).search);

        if (!parameters.has('intake')) {
            return;
        }

        openedIntake.current = true;
        openIntake.current();
    }, [page.url]);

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
                    prepare={offering.prepare === null ? null : { href: offering.prepare, courses: urls.courses }}
                    choices={choices}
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

    /**
     * The roster of one offering is a read, so it opens in the drawer rather than on a surface of its own.
     * The desk already serves that read for the reference it is given, so the drawer asks for it and the
     * body follows the prop back in instead of carrying a second copy of the rows.
     */
    function showRoster(offering: DeliveryOffering) {
        router.reload({
            only: ['roster'],
            data: { offering: offering.external ?? offering.id },
        });
        desk.show({
            title: offering.title ?? offering.external ?? 'Offering roster',
            subtitle: `${offering.term ?? 'No term set'} · learners consumed from the registrar feed`,
            body: <OfferingRoster offering={offering} />,
        });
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
            overlay={desk.overlay}
        >
            {receipt && <DeliveryReceipt text={receipt} />}
            <DeliveryPipeline pipeline={pipeline} />
            <AllocationRequestQueue requests={allocationRequests} />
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
                showRoster={showRoster}
                intake={intake}
                importFeed={importFeed}
                exportUrl={transfer.export}
            />
        </Register>
    );
}
