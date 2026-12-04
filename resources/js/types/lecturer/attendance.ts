export type AttendanceState = 'closed' | 'open' | 'scheduled';

export type AttendanceRegisterRow = {
    id: string;
    title: string;
    course: string;
    date: string;
    time: string;
    method: string;
    methodTone: 'qr' | 'manual';
    present: number;
    absent: number;
    state: AttendanceState;
    action: 'Register' | 'Plan';
    registerUrl: string;
};

export type AttendanceBand = {
    label: string;
    count: number;
    color: string;
};

export type AttendanceLearner = {
    value: string;
    name: string;
    matric: string;
    percent: number;
    counted: number;
    total: number;
};

export type AttendanceOffering = {
    id: string;
    label: string;
};

export type AttendanceDesk = {
    offering: AttendanceOffering;
    registers: AttendanceRegisterRow[];
    weekCount: number;
    openSessionId: string | null;
    bands: AttendanceBand[];
    below: number;
    learners: AttendanceLearner[];
    sessionCount: number;
    report: string;
};

export type LecturerAttendancePage = {
    desk: AttendanceDesk | null;
    lookup: string;
    template: string;
    /** Course workspace for the open offering; null on the offering picker. */
    workspace: string | null;
};
