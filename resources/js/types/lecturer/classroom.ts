/** Wire shape for the lecturer Live classroom screen, rendered from `/lecturer/classroom`. */

/** The four states a lecturer's class row can be in; string-backed, computed server-side. */
export type LecturerClassroomState = 'live' | 'scheduled' | 'completed' | 'cancelled';

/** One class row in the register. */
export type LecturerClassroomSession = {
    id: string;
    code: string;
    title: string;
    starts: string;
    startsAtIso: string;
    duration: string;
    mode: string;
    modeTone: 'sky' | 'slate';
    attendees: number;
    capacity: number;
    state: LecturerClassroomState;
    stateLabel: string;
};

/** The one session currently inside its start/end window, or null. */
export type LecturerClassroomRoom = {
    id: string;
    code: string;
    title: string;
    starts: string;
    ends: string;
    elapsed: string;
    presenter: string;
    presentLabel: string;
    enrolledLabel: string;
    meeting: {
        label: string;
        embeddable: boolean;
        embedUrl: string | null;
        joinUrl: string | null;
    } | null;
    meetingNote: string;
    meetingAction: string;
};

/** One recorded class material. */
export type LecturerClassroomRecording = {
    id: string;
    title: string;
    code: string;
    module: string;
    date: string;
};

/** The frozen prop contract for the lecturer Live classroom screen (handoff §5). */
export type LecturerClassroomData = {
    description: string;
    semester: string | null;
    room: LecturerClassroomRoom | null;
    sessionsBadge: string;
    sessions: LecturerClassroomSession[];
    recordings: LecturerClassroomRecording[];
    note: string;
};
