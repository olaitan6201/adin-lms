export interface Session {
    id: string;
    course: string;
    title: string;
    date: string;
    time: string;
    method: string;
    state: string;
    present: number;
    absent: number;
    excused: number;
}

export const registerStatuses = ['present', 'absent', 'excused'] as const;

export type RegisterStatus = typeof registerStatuses[number];

export type RegisterMark = RegisterStatus | '';

export interface RosterLearner {
    value: string;
    name: string;
    matric: string;
    mark: RegisterMark;
}

export interface Learner {
    value: string;
    name: string;
    matric: string;
    percent: number;
    counted: number;
    total: number;
}

export type AttendanceBand = {
    label: string;
    count: number;
    color: string;
    upperExclusive: number | null;
};

/**
 * One class register. `participants` is the cohort and `staff` the lecturers allocated to teach it; both can
 * hold a mark on the class, so the sections stay apart and the learner measures count `participants` only.
 */
export type Register = {
    session: Session;
    participants: RosterLearner[];
    staff: RosterLearner[];
    store: string;
};
