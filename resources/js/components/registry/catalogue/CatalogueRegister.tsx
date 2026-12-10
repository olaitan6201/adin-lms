import { Register } from '@/components/registry/Desk';
import { DeliveryPipeline } from '@/components/registry/delivery/DeliveryPipeline';
import type { CatalogueData } from '@/types/registry/catalogue';
import { CatalogueOfferingList } from './CatalogueOfferingList';

/**
 * The staff course catalogue: a read-only browse of the institution's offerings. The pipeline cards and
 * the filter row narrow the register on the server, the table lists the offering facts, and the pager
 * moves through them. Nothing on this surface writes, so there is no header action and no drawer.
 */
export function CatalogueRegister({
    pipeline,
    offerings,
    pagination,
    total,
    state,
    filters,
    choices,
    routes,
}: CatalogueData) {
    return (
        <Register
            eyebrow="Academic"
            title="Course catalogue"
            description="Every course offering this institution has registered, with its term, instructors, roster size and lifecycle state. The catalogue reads the same authorised rows the delivery desks serve and changes nothing."
            actions={null}
            overlay={null}
        >
            <DeliveryPipeline pipeline={pipeline} />
            <CatalogueOfferingList
                offerings={offerings}
                pagination={pagination}
                total={total}
                state={state}
                filters={filters}
                choices={choices}
                lecturers={routes.lecturers}
                pageUrl={routes.page}
            />
        </Register>
    );
}
