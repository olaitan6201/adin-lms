/**
 * The learner's course player: one lesson at a time, with the course's own content list and progress.
 *
 * The lesson rows themselves are the shared `LessonCatalogue` shape (`learning/contracts`), so the
 * player and the authoring desk release exactly the same content. This file holds only the chrome the
 * prototype adds around them.
 */

/** One measurable progress line; a line the server cannot measure is absent from the list, never zeroed. */
export type StudentPlayerMeter = {
    label: string;
    value: number;
    caption: string;
};

/** A material attached to the lesson being read, in the compact list the prototype uses. */
export type StudentPlayerResource = {
    id: string;
    name: string;
    typeLabel: string | null;
    sizeLabel: string | null;
    downloadHref: string | null;
};

/** Work the lesson sets: a quiz or an assignment, with the words that say what state it is in. */
export type StudentPlayerActivity = {
    id: string;
    title: string;
    kindLabel: string;
    detailLabel: string;
    href: string;
};

/** The lesson before or after this one, by position. The page words the label from `position`. */
export type StudentPlayerNeighbour = {
    id: string;
    position: number;
    title: string;
};

export type StudentCoursePlayerData = {
    header: {
        code: string;
        mode: string | null;
        lecturer: string | null;
        progress: number;
    };
    meters: StudentPlayerMeter[];
    questionHref: string | null;
    integrationHref: string | null;
    resources: StudentPlayerResource[];
    activities: StudentPlayerActivity[];
    /** What the course sets out to teach, in the order the curriculum register lists it. */
    outcomes: string[];
    currentId: string | null;
    previous: StudentPlayerNeighbour | null;
    next: StudentPlayerNeighbour | null;
    /** When the lesson being read was last changed, in the prototype's `12 Nov 2026` form. */
    updatedLabel: string | null;
    /** The offline library address while this app serves one. The page still drops the control for a lesson with no file to keep. */
    offlineHref: string | null;
};

export type StudentCoursePlayerProps = {
    /** The course's own address. The outline link goes there bare, and a lesson visit joins its segments. */
    base: string;
    title: string;
    lessons: import('@/components/learning/contracts').Lesson[];
    player: StudentCoursePlayerData;
};
