/** Wire shapes published by App\Http\Resources\Admin\QualityDeskResource. */

export type DeskRun = {
    id: string;
    sequence: number;
    scope: string;
    state: string;
    completedAt: string | null;
};

export type DeskSummary = {
    scope: string;
    lastRun: string;
    coursesInScope: number;
    checksRun: number;
    passed: number;
    watch: number;
    failed: number;
    percent: number;
};

export type DeskCheck = {
    id: string;
    course: string;
    area: string;
    rule: string;
    evidence: string;
    state: string;
    result: string;
    tone: string;
};

export type DeskFinding = {
    id: string;
    title: string;
    course: string;
    owner: string;
    age: string;
    state: string;
    label: string;
    tone: string;
    severity: string;
    dot: string;
    /** The label of the next decision, or null once the finding is closed. */
    decision: string | null;
    /** The decision endpoint for this finding, or null while no control can be offered. */
    href: string | null;
};

export type DeskQueueItem = {
    subject: string;
    submittedBy: string;
    submitted: string;
    area: string;
    state: string;
    href: string | null;
};

export type DeskActions = {
    run: string;
    export: string;
    structure: string | null;
};
