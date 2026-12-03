/** Wire shape for the lecturer course workspace, rendered from `/lecturer/courses/{offering}`. */

export type WorkspaceHeader = {
    eyebrow: string;
    title: string;
    meta: string[];
};

export type WorkspaceOverview = {
    tiles: { label: string; value: string }[];
    progress: { label: string; value: number | null }[];
    attention: { icon: string; tone: 'amber' | 'rose'; title: string; meta: string }[];
    details: { label: string; value: string }[];
    students: { total: number; rows: { id: string; name: string; completion: number | null }[] };
};

export type WorkspaceModuleRow = {
    id: string;
    order: number;
    title: string;
    items: number;
    completion: number;
    state: string;
    stateLabel: string;
    published: boolean;
};

export type WorkspaceResourceRow = {
    id: string;
    title: string;
    lesson: string;
    type: string;
    size: string | null;
    version: string | null;
    updated: string;
    state: string;
    stateLabel: string;
};

export type WorkspaceAssignmentRow = {
    id: string;
    title: string;
    submitted: number;
    total: number;
    state: 'open' | 'scheduled' | 'closed';
    stateLabel: string;
    due: string | null;
    href: string;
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
    counts: { content: number; resources: number; assignments: number };
    overview: WorkspaceOverview;
    content: WorkspaceModuleRow[];
    resources: WorkspaceResourceRow[];
    assignments: WorkspaceAssignmentRow[];
    gradebook: WorkspaceGradebook | null;
    attendance: WorkspaceAttendance;
    discussion: { title: string; copy: string; href: string };
    note: string;
};
