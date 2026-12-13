/**
 * The learner's communication screen. Every visible word on a row is the server's, the way
 * `types/student/assignments.ts` states its register: the page only places the words it is given.
 */

/** A course forum or a study group — the two spaces differ only in what their count measures. */
export type CommunicationSpace = {
    id: string;
    name: string;
    /** The offering's course code, from the same scope the course register is built on. */
    code: string;
    /** Threads for a forum, members for a group. The pane names the column. */
    count: number;
    posts: number;
    /** The newest visible post, or the app's own absence word — never an em dash. */
    last: string;
    /** `null` leaves the door out: a group with no space of its own has nothing to open. */
    href: string | null;
};

/** One message in a conversation, told from this learner's side. */
export type MessageBubble = {
    id: string;
    mine: boolean;
    body: string;
    at: string;
};

/** A conversation is the pair this learner forms with one other person; there is no subject column. */
export type MessageThread = {
    id: string;
    peer: string;
    /** The first line of the newest message. */
    preview: string;
    at: string;
    /** The course board the pair share, or `null` when they share none: writing happens on a board. */
    href: string | null;
    messages: MessageBubble[];
};

export type StudentCommunicationData = {
    description: string;
    forums: CommunicationSpace[];
    groups: CommunicationSpace[];
    conversations: MessageThread[];
    settingsHref: string | null;
    note: string;
};
