/** Wire shape for the lecturer course workspace, rendered from `/lecturer/courses/{offering}`. */

import type { ContentReleaseState } from '@/types/registry/content';

export type WorkspaceHeader = {
    eyebrow: string;
    title: string;
    meta: string[];
};

export type WorkspaceLinks = {
    courses: string;
    integrations: string | null;
    preview: string;
    roster: string;
    assignments: string;
    gradebook: string;
    attendance: string;
    addLesson: string;
};

export type WorkspaceContentDefaults = {
    position: number;
};

export type WorkspaceTabId =
    | 'overview'
    | 'content'
    | 'resources'
    | 'discussions';

export type WorkspaceAttention =
    | { icon: string; tone: 'amber' | 'rose'; title: string; meta: string; tab: WorkspaceTabId }
    | { icon: string; tone: 'amber' | 'rose'; title: string; meta: string; href: string };

export type WorkspaceOverview = {
    tiles: { label: string; value: string }[];
    progress: { label: string; value: number | null }[];
    attention: WorkspaceAttention[];
    details: { label: string; value: string }[];
    students: { total: number; rows: { id: string; name: string; completion: number | null }[] };
};

export type WorkspaceRosterRow = {
    id: string;
    name: string;
    matric: string;
    completion: number | null;
};

export type WorkspaceRoster = {
    total: number;
    rows: WorkspaceRosterRow[];
};

export type WorkspaceModuleRow = {
    id: string;
    order: number;
    title: string;
    kind: string;
    activity: string | null;
    opensAt: string | null;
    closesAt: string | null;
    items: number;
    completion: number;
    state: ContentReleaseState;
    stateLabel: string;
    published: boolean;
    edit: string;
    update: string;
    materials: string;
};

export type WorkspaceResourceRow = {
    id: string;
    title: string;
    lesson: string;
    type: string;
    size: string | null;
    version: string | null;
    updated: string;
    state: ContentReleaseState;
    stateLabel: string;
    detail: string;
};

export type WorkspaceGradebook = {
    columns: { title: string; short: string; maximum: string }[];
    rows: {
        id: string;
        student: string;
        matric: string;
        marks: string[];
        total: string | null;
        grade: string | null;
        state: string | null;
        stateLabel: string | null;
    }[];
};

export type WorkspaceAttendance = {
    percentage: number | null;
    rows: {
        id: string;
        title: string;
        date: string;
        status: 'scheduled' | 'held' | 'cancelled';
        statusLabel: string;
        marked: number;
        present: number;
        percentage: number | null;
    }[];
};

export type LecturerWorkspaceData = {
    header: WorkspaceHeader;
    links: WorkspaceLinks;
    defaults: WorkspaceContentDefaults;
    counts: { content: number; resources: number };
    overview: WorkspaceOverview;
    content: WorkspaceModuleRow[];
    resources: WorkspaceResourceRow[];
    gradebook: WorkspaceGradebook | null;
    attendance: WorkspaceAttendance;
    discussion: { title: string; copy: string; href: string };
    note: string;
};
