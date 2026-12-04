/** An offering lifecycle state, matching the OfferingStatus wire values. */
export type LecturerCourseState = 'draft' | 'published' | 'unpublished' | 'archived';

/** One teaching allocation listed in the allocated-courses table. */
export type LecturerCourseListRow = {
    id: string;
    code: string;
    title: string;
    term: string | null;
    mode: string | null;
    state: LecturerCourseState;
    stateLabel: string;
    enrolled: number;
    completion: number | null;
    openHref: string | null;
    classroomHref: string | null;
    assignmentsHref: string;
};

/** A header destination for the courses screen; null means the action is not offered. */
export type LecturerCoursesLinks = {
    workload: string | null;
};

/** The write and lookup endpoints behind the Request allocation dialog. */
export type LecturerCoursesRoutes = {
    request: string;
    offerings: string;
};

/** One measured teaching-workload figure; unmeasurable rows are omitted by the server. */
export type LecturerWorkloadRow = {
    label: string;
    value: string;
};

/** One outstanding preparation item with a server-supplied presentation tone. */
export type LecturerPreparationRow = {
    id: string;
    label: string;
    state: { value: string; label: string };
    tone: 'emerald' | 'amber' | 'rose' | 'slate';
};

/** One released-result band; the count is a student count, not a percentage. */
export type LecturerStudentBand = {
    key: 'strong' | 'steady' | 'borderline' | 'risk';
    label: string;
    count: number;
    color: string;
};

/** The released-result distribution, or null when no student is enrolled. */
export type LecturerStudentBands = {
    total: number;
    bands: LecturerStudentBand[];
    unbanded: number;
    subtitle: string;
    basis: string;
};

/** The frozen prop contract for the lecturer My courses screen (handoff §5). */
export type LecturerCoursesData = {
    description: string;
    semester: string | null;
    links: LecturerCoursesLinks;
    routes: LecturerCoursesRoutes;
    counts: { courses: number; students: number };
    courseBadge: string;
    studentBadge: string;
    progressBasis: string;
    courses: LecturerCourseListRow[];
    workload: LecturerWorkloadRow[];
    preparation: LecturerPreparationRow[];
    preparationOverflow: number;
    students: LecturerStudentBands | null;
};
