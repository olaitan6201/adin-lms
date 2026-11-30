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

export interface DeliveryOffering {
    id: string;
    external: string | null;
    code: string | null;
    title: string | null;
    term: string | null;
    section: string | null;
    mode: string | null;
    instructors: string[];
    students: number;
    sessions: number;
    completion: number | null;
    state: DeliveryState;
    approvedBy: string | null;
    approvedAt: string | null;
    allocated: boolean;
    unpublish: string;
}

export interface PipelineStage {
    state: DeliveryState;
    offerings: number;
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

export interface DeliveryDeskData {
    pipeline: PipelineStage[];
    offerings: DeliveryOffering[];
    total: number;
    roster: DeliveryRoster | null;
    routes: {
        page: string;
        offerings: string;
    };
}
