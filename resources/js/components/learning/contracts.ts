import type { Meeting } from '@/types/learning/classroom';

export interface Workspace {
    base: string;
    title: string;
    staff: boolean;
}
/** The lecture's own recording, streamed from a source that expires. It is played, never saved. */
export interface Media {
    type: string;
    src: string;
}
export interface Version {
    transcript: string | null;
    caption: string | null;
    media: Media | null;
    revision: number;
    author: string | null;
    image: string | null;
    body: string | null;
    external_url: string | null;
    /** A file the reader may keep. Null whenever the release rule withholds it, and always null for media. */
    download: string | null;
}
export interface Material {
    id: string;
    title: string;
    opens_at: string | null;
    closes_at: string | null;
    download_allowed: boolean;
    versions: Version[];
}
export interface Lesson {
    locked: boolean;
    prerequisite_id: string | null;
    published: boolean;
    id: string;
    title: string;
    position: number;
    kind: string;
    duration_minutes: number | null;
    body: string | null;
    opens_at: string | null;
    closes_at: string | null;
    completed_at: string | null;
    revision?: number;
    last_edited_by?: string | null;
    materials: Material[];
}
export interface Participant {
    id: string;
    full_name: string;
}
export interface Session {
    questionsUrl?: string;
    accepts_marks: boolean;
    id: string;
    title: string;
    starts_at: string;
    ends_at: string;
    status: string;
    meeting_url: string | null;
    meeting?: Meeting | null;
    recording_material_id: string | null;
    mark: string | null;
    revision?: number;
    last_edited_by?: string | null;
}
export interface Choice {
    id: string;
    title: string;
}

type Week = {
    title: string;
    body: string;
};
type Snapshot = {
    title: string;
    introduction: string;
    weeks: Week[];
    shell: {
        external_offering_id: string;
        section: string | null;
        delivery_mode: string | null;
    };
};
export type Plan = {
    id: string;
    revision: number;
    snapshot: Snapshot;
    author: string;
    reviewer: string | null;
    reason: string | null;
    status: string;
    submitted_at: string;
    reviewed_at: string | null;
    canDecide: boolean;
};
