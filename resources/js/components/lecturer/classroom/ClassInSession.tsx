import type { ReactNode } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import type { LecturerClassroomRoom } from '@/types/lecturer/classroom';

const JOIN_CONTROL = 'btn btn-sm border-white/20 bg-white/10 text-white hover:bg-white/15';
const PANEL_LABEL = 'text-[11px] font-semibold uppercase tracking-wider text-ink-300';
const PANEL_LINE = 'mt-0.5 text-[11.5px] text-ink-200';

/** The room is the live class's own window; the subtitle names it by code and time. */
function roomSubtitle(room: LecturerClassroomRoom): string {
    return `${room.code} · ${room.starts}–${room.ends}`;
}

/** The one anchor this page offers, and only when the server named a real URL. */
function joinHref(room: LecturerClassroomRoom): string | null {
    if (room.meetingAction === '' || room.meeting === null) {
        return null;
    }

    return room.meeting.joinUrl;
}

/** A provider room plays in the portal; a stored link opens with its own provider. */
function meetingLine(embeddable: boolean, joinUrl: string | null): string {
    if (embeddable) {
        return 'Plays in this portal.';
    }

    if (joinUrl !== null) {
        return 'Opens with its provider.';
    }

    return 'No meeting link.';
}

function mediaPanel(room: LecturerClassroomRoom): ReactNode {
    const meeting = room.meeting;

    if (meeting !== null && meeting.embeddable && meeting.embedUrl !== null) {
        return (
            <div className="aspect-video overflow-hidden rounded-lg border border-white/10 bg-black">
                <iframe
                    title={`${meeting.label} room for ${room.title}`}
                    src={meeting.embedUrl}
                    className="h-full w-full"
                    allow="camera; microphone; fullscreen; display-capture; autoplay; clipboard-write"
                    referrerPolicy="strict-origin-when-cross-origin"
                    allowFullScreen
                />
            </div>
        );
    }

    return (
        <div className="grid-paper flex aspect-video items-center justify-center rounded-lg bg-ink-800 p-4">
            <div className="text-center">
                <div className="mx-auto flex size-12 items-center justify-center rounded-xl bg-white/10 text-white">
                    <Icon name="monitor" className="size-6" />
                </div>
                <p className="mt-3 text-[13px] font-medium text-white">{room.presenter}</p>
            </div>
        </div>
    );
}

function meetingPanel(room: LecturerClassroomRoom): ReactNode {
    const meeting = room.meeting;

    if (meeting === null) {
        return (
            <div className="learning-room-panel rounded-lg p-3">
                <p className={PANEL_LABEL}>Meeting</p>
                <p className="mt-1 text-[13px] font-medium text-white">No meeting link</p>
            </div>
        );
    }

    return (
        <div className="learning-room-panel rounded-lg p-3">
            <p className={PANEL_LABEL}>Meeting</p>
            <p className="mt-1 text-[13px] font-medium text-white">{meeting.label}</p>
            <p className={PANEL_LINE}>{meetingLine(meeting.embeddable, meeting.joinUrl)}</p>
        </div>
    );
}

/** Both counts are register figures, printed as text rather than a meter. */
function sidePanels(room: LecturerClassroomRoom): ReactNode {
    return (
        <>
            <div className="learning-room-panel rounded-lg p-3">
                <p className={PANEL_LABEL}>Attendance</p>
                <p className="mt-1 text-[13px] font-medium text-white">{room.presentLabel}</p>
                <p className={PANEL_LINE}>{room.enrolledLabel}</p>
            </div>
            {meetingPanel(room)}
        </>
    );
}

function footer(room: LecturerClassroomRoom): ReactNode {
    const href = joinHref(room);

    return (
        <div className="flex flex-wrap items-center gap-2 border-t border-white/10 px-4 py-2.5">
            <span className="text-[11.5px] text-ink-200">{room.meetingNote}</span>
            {href !== null && (
                <a
                    className={`ml-auto ${JOIN_CONTROL}`}
                    href={href}
                    target="_blank"
                    rel="noopener noreferrer"
                >
                    {room.meetingAction}
                </a>
            )}
        </div>
    );
}

export function ClassInSession({ room }: { room: LecturerClassroomRoom }) {
    return (
        <Card
            title="Class in session"
            subtitle={roomSubtitle(room)}
            actions={<Badge tone="rose">In session</Badge>}
        >
            <div className="overflow-hidden rounded-xl border border-ink-200 bg-ink-900">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-2.5">
                    <div className="flex min-w-0 items-center gap-2">
                        <span className="size-2.5 shrink-0 rounded-full bg-rose-500" aria-hidden="true" />
                        <span className="text-[12.5px] font-medium text-white">{room.title}</span>
                    </div>
                    <span className="font-mono text-[12px] text-ink-300">{room.elapsed}</span>
                </div>
                <div className="grid grid-cols-1 gap-3 p-4 md:grid-cols-3">
                    <div className="min-w-0 md:col-span-2">{mediaPanel(room)}</div>
                    <div className="flex flex-col gap-3">{sidePanels(room)}</div>
                </div>
                {footer(room)}
            </div>
        </Card>
    );
}
