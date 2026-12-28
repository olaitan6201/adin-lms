export const deliveryStates = ['draft', 'published', 'unpublished', 'archived'] as const;

export type DeliveryState = (typeof deliveryStates)[number];

export const stateLabels: Record<DeliveryState, string> = {
    draft: 'Draft',
    published: 'Published',
    unpublished: 'Unpublished',
    archived: 'Archived',
};

export const stateHints: Record<DeliveryState, string> = {
    draft: 'Prepared structure, not visible to students yet',
    published: 'Visible to enrolled students',
    unpublished: 'Withdrawn; enrolled records and results are kept',
    archived: 'Closed, results retained',
};

export const stateTones: Record<DeliveryState, string> = {
    draft: 'slate',
    published: 'emerald',
    unpublished: 'amber',
    archived: 'sky',
};

export const modeLabels: Record<string, string> = {
    online: 'Online',
    blended: 'Blended',
    'face-to-face': 'Face-to-face',
};

export const enrolmentLabels: Record<string, string> = {
    registered: 'Enrolled',
    withdrawn: 'Withdrawn',
};

export interface AllocationMember {
    id: string;
    name: string;
}

export interface DeliveryOffering {
    id: string;
    external: string | null;
    curriculum_course_id: string | null;
    semester_id: string | null;
    code: string | null;
    title: string | null;
    term: string | null;
    section: string | null;
    mode: string | null;
    instructors: string[];
    lead: AllocationMember | null;
    assistants: AllocationMember[];
    students: number;
    sessions: number;
    /** Lessons the offering already holds, which structure copy needs empty. */
    lessons: number;
    /** Whether the offering already took its structure from another term. */
    copied: boolean;
    completion: number | null;
    state: DeliveryState;
    approvedBy: string | null;
    approvedAt: string | null;
    allocated: boolean;
    /** Where the desk posts a preparation decision, null for the states the lifecycle refuses it from. */
    prepare: string | null;
    /** Where the desk posts a publication decision, null for the states the lifecycle refuses it from. */
    publish: string | null;
    unpublish: string | null;
    archive: string | null;
    allocation: string;
    /** The content library desk for this offering. */
    content: string;
    /** The live classroom desk scoped to this offering. */
    classroom: string;
    /** The course overview desk for the catalogue course, null without a curriculum listing. */
    overview: string | null;
}

export interface PipelineStage {
    state: DeliveryState;
    offerings: number;
    /** The register narrowed to this state, or the whole register when the card is already applied. */
    href: string;
    active: boolean;
}

/**
 * The neighbouring register pages, and where this page sits: the record window inside the filtered
 * match and its place in the run of pages, so the table cannot read like the whole register.
 */
export interface DeliveryPagination {
    previous: string | null;
    next: string | null;
    current: number;
    last: number;
    from: number | null;
    to: number | null;
}

/**
 * The register facets the server applied, echoed back so the filter row can show what the table was
 * narrowed by. `termLabel` and `leadLabel` carry the names a uuid cannot show on its own.
 */
export interface DeliveryRegisterFilters {
    q: string | null;
    term: string | null;
    termLabel: string | null;
    section: string | null;
    mode: string | null;
    lead: string | null;
    leadLabel: string | null;
}

/** The facet names the register can be narrowed by, in the order the filter row shows them. */
export const deliveryFacets = ['q', 'term', 'section', 'mode', 'lead'] as const;

/** How many of the served facets are in play, which is the count the Filters button badges. */
export function activeFacets(filters: DeliveryRegisterFilters): number {
    return deliveryFacets.filter((facet) => filters[facet] !== null).length;
}

export interface RosterRow {
    matric: string | null;
    name: string;
    programme: string | null;
    status: 'registered' | 'withdrawn';
    enrolledAt: string | null;
}

export interface DeliveryRoster {
    offering: {
        id: string;
        external: string | null;
        course: string | null;
    };
    metrics: [string, string, string?][];
    rows: RosterRow[];
}

/** One allocation request a lecturer filed from their courses screen. */
export interface AllocationRequestRow {
    id: string;
    lecturer: string;
    course: string;
    context: string | null;
    note: string | null;
    requested: string;
}

export interface DeliveryDeskData {
    pipeline: PipelineStage[];
    offerings: DeliveryOffering[];
    /** Offerings matching the state the register is narrowed to, which is the badge the table shows. */
    total: number;
    state: DeliveryState | null;
    /** The register facets applied alongside the pipeline state. */
    filters: DeliveryRegisterFilters;
    pagination: DeliveryPagination;
    /** The desk's own file endpoints: the register download for the state in play and the blank feed. */
    transfer: { export: string; template: string };
    roster: DeliveryRoster | null;
    /** Courses lecturers asked the academic office to assign them, newest first. */
    allocationRequests: AllocationRequestRow[];
    routes: {
        page: string;
        offerings: string;
    };
}
