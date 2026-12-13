/** One registered course card. A null label means the record has no such value, so the segment is omitted. */
export type StudentCourseCard = {
    id: string;
    code: string;
    title: string;
    /** Null when no lecturer is allocated to the offering. */
    lecturer: string | null;
    /** Null when the offering carries no delivery mode. */
    mode: string | null;
    progress: number;
    lessonsCompleted: number;
    lessonsTotal: number;
    /** Null when every released lesson is complete or the course has no lessons yet. */
    nextLesson: string | null;
    href: string;
};

/** The four states a lesson can be in for this learner, derived from progress and access rules. */
export type StudentChecklistState = 'complete' | 'in progress' | 'available' | 'locked';

/** One static lesson row in the checklist; the register does not open lessons from here. */
export type StudentChecklistRow = {
    id: string;
    sequence: string;
    title: string;
    state: StudentChecklistState;
    stateLabel: string;
};

/** Payload for the learner's course register. */
export type StudentCoursesData = {
    description: string;
    courses: StudentCourseCard[];
    /** Null when the learner has no registered course to list lessons for. The id is the course being shown. */
    checklist: { id: string; code: string; rows: StudentChecklistRow[] } | null;
    /** Null means the lookup is not mounted, so the switcher is absent rather than disabled. */
    courseOptionsHref: string | null;
    /** Null means the destination is unavailable, so the control is not rendered. */
    downloadsHref: string | null;
    timetableHref: string | null;
};
