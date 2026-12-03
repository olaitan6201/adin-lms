export type CourseDefinition = {
    id: string;
    title: string;
    purpose: string;
    outline: string | null;
    credits: string;
    level: string | null;
    semesterPosition: number;
    compulsory: boolean;
    category: string | null;
    requirementMode: string | null;
    programme: string | null;
    version: number | null;
    state: string | null;
    approvedAt: string | null;
};

export type CourseOutcome = {
    id: string;
    statement: string;
    mapped: string[];
};

export type CoursePrerequisite = {
    id: string;
    code: string | null;
    title: string | null;
};

export type CourseOffering = {
    id: string;
    label: string;
    context: string | null;
    listing: string | null;
    mode: string | null;
    state: string | null;
    lecturers: string[];
    learners: number;
};

export type CourseRecordData = {
    id: string;
    code: string;
    department: string | null;
    listedAt: string | null;
    listings: number;
    definition: CourseDefinition | null;
    outcomes: CourseOutcome[];
    prerequisites: CoursePrerequisite[];
    offerings: CourseOffering[];
};

export type CourseModule = {
    id: string;
    offering: string;
    position: number;
    title: string;
    kind: string;
    state: string;
    materials: number;
};

export type CoursePolicyItem = {
    id: string;
    component: string;
    source: string | null;
    kind: string | null;
    weight: string;
    maximum: string;
};

export type CoursePolicy = {
    offering: string;
    name: string;
    version: string;
    rounding: string;
    total: string;
    items: CoursePolicyItem[];
};

export type CourseDeskRoutes = {
    revision: string | null;
    /** The content library desk of the course's latest offering, null when it has none. */
    content: string | null;
    /** The quality assurance desk, null when the reader cannot open it. */
    qa: string | null;
};

export type CourseDeskData = {
    course: CourseRecordData;
    structure: CourseModule[];
    policy: CoursePolicy | null;
    routes: CourseDeskRoutes;
};
