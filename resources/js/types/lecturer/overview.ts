/** A pending destination for a header or section action; null means the action is not offered. */
export type LecturerOverviewLinks = {
    courses: string | null;
    calendar: string | null;
};

/** One metric tile: a figure never trends, a change carries the server's signed value. */
export type LecturerOverviewTile = {
    id: string;
    label: string;
    value: string | null;
    figure: string | null;
    figureLabel: string | null;
    change: string | null;
    changeTone: 'up' | 'down' | null;
    changeLabel: string | null;
    icon: string;
    spark: { values: number[]; label: string } | null;
};

/** One teaching allocation in the selected semester. */
export type LecturerCourseRow = {
    id: string;
    code: string;
    title: string;
    term: string | null;
    mode: string | null;
    enrolled: number;
    completion: number | null;
    openHref: string | null;
    /** Authoring desk for this course, where material is uploaded. */
    learningHref: string;
    /** Assessment desk for this course, where an assignment is created. */
    assessmentHref: string;
};

/** One live class or examination sitting inside the next seven days. */
export type LecturerSessionRow = {
    id: string;
    startsAt: string;
    startsAtIso: string;
    title: string;
    meta: string;
    href: string | null;
};

/** One submission version with no recorded mark. */
export type LecturerMarkingRow = {
    id: string;
    student: string;
    matric: string | null;
    assignment: string;
    submitted: string;
    late: boolean | null;
    markHref: string | null;
};

export type LecturerPerformanceRate = {
    id: string;
    label: string;
    value: number;
    color: string;
};

export type LecturerPerformanceSeries = {
    labels: string[];
    pointLabels: string[];
    values: number[];
};

/** Released-result performance; each half is omitted when the server cannot compute it. */
export type LecturerPerformance = {
    subtitle: string;
    series: LecturerPerformanceSeries | null;
    rates: LecturerPerformanceRate[];
    basis: string;
};

export type LecturerOverviewData = {
    greeting: string;
    description: string;
    semester: string | null;
    links: LecturerOverviewLinks;
    tiles: LecturerOverviewTile[];
    courses: LecturerCourseRow[];
    upcoming: LecturerSessionRow[];
    marking: LecturerMarkingRow[];
    markingNew: number;
    performance: LecturerPerformance;
};
