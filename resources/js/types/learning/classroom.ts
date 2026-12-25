export type OfferingScope = {
    id: string;
    label: string;
};
export type AnnouncementAudience = 'none' | 'students' | 'guardians';
export type ClassStatus = 'scheduled' | 'held' | 'cancelled';
export type MeetingProvider = 'jitsi' | 'daily' | 'meet' | 'zoom' | 'custom';

export type Meeting = {
    provider: MeetingProvider | null;
    label: string;
    embeddable: boolean;
    embedUrl: string | null;
    joinUrl: string | null;
    configured: boolean;
};

export type Room = {
    id?: string;
    title: string;
    elapsed: string;
    presenter: string;
    startsAt?: string;
    meetingUrl?: string | null;
    meeting?: Meeting | null;
    questionsUrl?: string;
    slide?: string;
    dividendQuestion?: string;
    eliminationQuestion?: string;
    joined: string;
    enrolled: string;
};

export type Recording = {
    id: string;
    title: string;
    course: string;
    date: string;
    length: string;
    views: string | number;
    transcript: string | null;
    resourceUrl?: string | null;
};

export type Archive = { recordings: Recording[] };

export type SessionDetails = {
    offering?: string;
    date: string;
    start: string;
    meetingProvider?: MeetingProvider | null;
    meetingLink: string;
    announcement?: string;
    status?: ClassStatus;
    recordingMaterialId?: string | null;
    revision?: number;
    lastEditedBy?: string | null;
    checkin?: string;
};

export type SessionDraft = {
    sessionId?: string;
    offering?: string;
    title: string;
    course: string;
    date: string;
    start: string;
    duration: string;
    meetingProvider: MeetingProvider | '';
    meetingLink: string;
    announcement: string;
    status?: ClassStatus;
    clearMeetingLink?: boolean;
    recordingMaterialId?: string | null;
    expectedRevision?: number;
};

export type ClassSession = {
    details?: SessionDetails;
    id: string;
    title: string;
    course: string;
    starts: string;
    startsAt: string;
    duration: string;
    mode: string;
    attendees: number;
    capacity?: number;
    state: string;
    recordingUrl?: string | null;
    recordingLookup?: string;
    attendanceUrl?: string | null;
    attendanceDataUrl?: string | null;
    questionsUrl?: string;
    contentUrl?: string | null;
};

export type SessionSave = (draft: SessionDraft) => void | Promise<void>;

export type ClassQuestion = {
    id: string;
    body: string;
    author: string;
    createdAt: string;
    answer: string | null;
    answeredBy: string | null;
    answerUrl: string | null;
};

export type ClassQuestions = {
    questions: ClassQuestion[];
    canAsk: boolean;
    canAnswer: boolean;
};
