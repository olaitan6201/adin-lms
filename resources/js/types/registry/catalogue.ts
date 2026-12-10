import type {
    DeliveryOffering,
    DeliveryPagination,
    DeliveryRegisterFilters,
    DeliveryState,
    PipelineStage,
} from './delivery';

/**
 * The closed institutional choice lists the catalogue filter row offers. They are the same lists the
 * delivery desk serves, restated here so a read surface does not depend on an intake module.
 */
export interface CatalogueChoices {
    terms: { value: string; label: string; }[];
    modes: string[];
    sections: string[];
}

/**
 * The row destinations the register decoration carries. The page service drops each one this viewer
 * cannot open, so a missing key means the desk would refuse them rather than that the offering differs.
 */
export interface CatalogueLinks {
    publish?: string | null;
    unpublish?: string | null;
    allocation?: string;
    content?: string;
    classroom?: string;
    overview?: string | null;
}

/** One catalogue row: the delivery register's facts, with only the destinations the viewer may open. */
export interface CatalogueOffering extends Omit<DeliveryOffering, keyof CatalogueLinks>, CatalogueLinks {}

/** The course catalogue page props, served by OfferingCataloguePage. */
export interface CatalogueData {
    pipeline: PipelineStage[];
    offerings: CatalogueOffering[];
    /** Offerings matching the state the register is narrowed to, which is the badge the table shows. */
    total: number;
    state: DeliveryState | null;
    /** The register facets applied alongside the pipeline state, echoed back by the server. */
    filters: DeliveryRegisterFilters;
    pagination: DeliveryPagination;
    choices: CatalogueChoices;
    routes: {
        page: string;
        /** The scoped lecturer lookup, null when this viewer has no desk that serves it. */
        lecturers: string | null;
    };
}
