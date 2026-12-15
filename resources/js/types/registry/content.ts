export const contentReleaseStates = ['draft', 'scheduled', 'published', 'restricted'] as const;

export type ContentReleaseState = (typeof contentReleaseStates)[number];

export const releaseLabels: Record<ContentReleaseState, string> = {
    draft: 'Draft',
    scheduled: 'Scheduled',
    published: 'Published',
    restricted: 'Restricted',
};

export const releaseTones: Record<ContentReleaseState, string> = {
    draft: 'amber',
    scheduled: 'sky',
    published: 'emerald',
    restricted: 'rose',
};

export const modeLabels: Record<string, string> = {
    online: 'Online',
    blended: 'Blended',
    'face-to-face': 'Face-to-face',
};

export interface ContentOffering {
    id: string;
    reference: string;
    title: string;
    context: string | null;
    delivery: string | null;
    lecturers: string[];
}

export interface ContentModule {
    id: string;
    order: number;
    title: string;
    kind: string;
    activity: string | null;
    duration: number | null;
    objectives: string | null;
    items: number;
    completion: number;
    state: ContentReleaseState;
    published: boolean;
    opensAt: string | null;
    closesAt: string | null;
    revision: number;
    lastEditedBy: string | null;
    update: string;
    materials: string;
}

export interface ContentResource {
    id: string;
    title: string;
    lesson: string;
    module: string;
    type: string;
    size: string | null;
    updated: string | null;
    version: string | null;
    revisions: number;
    state: ContentReleaseState;
    detail: string;
}

export interface ContentCheck {
    label: string;
    value: string;
    attention: boolean;
}

export interface ContentCounts {
    lessons: number;
    published: number;
    drafts: number;
    resources: number;
    revisions: number;
    withdrawn: number;
}

export interface ContentDefaults {
    position: number;
}

export interface ContentRoutes {
    page: string;
    report: string;
    lessons: string;
    addLesson: string;
    allowList: string;
}

export interface ContentDeskData {
    offering: ContentOffering;
    modules: ContentModule[];
    resources: ContentResource[];
    checks: ContentCheck[];
    counts: ContentCounts;
    defaults: ContentDefaults;
    routes: ContentRoutes;
}

export interface ContentRevision {
    revision: number;
    date: string;
    author: string;
    size: string | null;
    link: string | null;
    caption: boolean;
    transcript: boolean;
    external: boolean;
    restore: string | null;
}

export interface ContentResourceDetail {
    id: string;
    title: string;
    lesson: string;
    type: string;
    state: ContentReleaseState;
    access: {
        downloadAllowed: boolean;
        opensAt: string | null;
        closesAt: string | null;
    };
    current: {
        body: string | null;
        externalUrl: string | null;
    } | null;
    revisions: ContentRevision[];
    update: string;
    revision: string | null;
}
