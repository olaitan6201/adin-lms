export type AnnouncementRow = {
    id: string;
    body: string;
    scope: string;
    author: string;
    published: string;
    status: string;
};

export type ForumRow = {
    id: string;
    title: string;
    course: string;
    threads: number;
    posts: number;
    last_post: string;
    moderate: string | null;
};

export type GroupRow = {
    id: string;
    name: string;
    course: string;
    members: number;
    forums: number;
    posts: number;
    last_post: string;
};

export type ThreadRow = {
    id: string;
    title: string;
    forum: string;
    author: string;
    replies: number;
    updated: string;
    open: string | null;
};

export type ThreadRead = {
    list: ThreadRow[];
    hidden: number;
};

export type MessageRow = {
    id: string;
    body: string;
    author: string;
    mine: boolean;
    sent_at: string;
};

export type ConversationRow = {
    id: string;
    peer: string;
    count: number;
    updated: string;
    messages: MessageRow[];
};

/** Header labels come from CommunicationDeskPage::COLUMNS so the tables cannot drift from the rows. */
export type CommunicationColumns = {
    forums: string[];
    threads: string[];
    groups: string[];
    announcements: string[];
};

export type CommunicationLinks = {
    notificationSettings: string;
    inbox: string;
    /** Null when the actor cannot reach the delivery recovery desk, so no dead link is offered. */
    deliveryFailures: string | null;
};
