import type { Room } from '@/types/learning/study';
import { Card } from '@/components/ui/layout/Card';
import { StudyIcon } from './Parts';
import { SessionQuestionsButton } from './SessionQuestionsButton';

const roomControl = 'btn btn-sm border-white/10 bg-white/10 text-white disabled:opacity-60';

export function LiveRoom({ room }: { room: Room | null }) {
    return (
        <Card title="Live room preview" subtitle="Session questions and recorded attendance; join the meeting to take part">
            <div className="overflow-hidden rounded-xl border border-ink-200 bg-ink-900">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-white/10 px-4 py-2.5">
                    <div className="flex min-w-0 items-center gap-2">
                        <span className={`size-2.5 shrink-0 rounded-full ${room ? 'bg-rose-500' : 'bg-ink-500'}`} />
                        <span className="text-[12.5px] font-medium text-white">{room?.title ?? 'No class in session'}</span>
                    </div>
                    <span className="font-mono text-[12px] text-ink-300">
                        {room ? `${room.elapsed} since scheduled start` : '—'}
                    </span>
                </div>
                <div className="grid grid-cols-1 gap-3 p-4 md:grid-cols-3">
                    <div className="min-w-0 md:col-span-2">
                        {room?.meeting?.embeddable && room.meeting.embedUrl ? (
                            <div className="aspect-video overflow-hidden rounded-lg border border-white/10 bg-black">
                                <iframe
                                    title={`${room.meeting.label} room for ${room.title}`}
                                    src={room.meeting.embedUrl}
                                    className="h-full w-full"
                                    allow="camera; microphone; fullscreen; display-capture; autoplay; clipboard-write"
                                    referrerPolicy="strict-origin-when-cross-origin"
                                    allowFullScreen
                                />
                            </div>
                        ) : (
                            <div className="grid-paper flex aspect-video items-center justify-center rounded-lg bg-ink-800 p-4">
                                <div className="text-center">
                                    <div className="mx-auto flex size-12 items-center justify-center rounded-xl bg-white/10 text-white">
                                        <StudyIcon name="monitor" className="size-6" />
                                    </div>
                                    <p className="mt-3 text-[13px] font-medium text-white">
                                        {room ? room.presenter : 'No class is in session right now'}
                                    </p>
                                    <p className="mt-1 text-[11.5px] text-ink-300">
                                        {room?.meeting?.joinUrl
                                            ? 'This meeting opens with its own provider.'
                                            : 'Scheduled classes and meeting links appear below.'}
                                    </p>
                                    {room?.meeting?.joinUrl && (
                                        <a
                                            className="btn btn-sm mt-3 border-white/20 bg-white/10 text-white hover:bg-white/15"
                                            href={room.meeting.joinUrl}
                                            target="_blank"
                                            rel="noopener noreferrer"
                                        >
                                            Join {room.meeting.label}
                                        </a>
                                    )}
                                    {room && !room.meeting && (
                                        <p className="mt-2 text-[11.5px] text-ink-300">No meeting link has been added.</p>
                                    )}
                                </div>
                            </div>
                        )}
                    </div>
                    <div className="flex flex-col gap-3">
                        <div className="learning-room-panel rounded-lg p-3">
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-300">Questions</p>
                            <p className="mt-2 text-[12px] leading-relaxed text-ink-200">
                                {room?.questionsUrl
                                    ? 'Open Questions to ask about this session and read staff replies.'
                                    : 'Questions are available from a scheduled session’s details.'}
                            </p>
                        </div>
                        <div className="learning-room-panel rounded-lg p-3">
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-300">Present</p>
                            <p className="mt-1 text-lg font-semibold text-white tnum">{room?.joined ?? '—'}</p>
                            <p className="mt-0.5 text-[11.5px] text-ink-300">
                                {room ? room.enrolled : 'No active session register'}
                            </p>
                            {room && <p className="mt-1 text-[11.5px] text-ink-300">Attendance register, not live meeting presence</p>}
                        </div>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2 border-t border-white/10 px-4 py-2.5">
                    <button
                        type="button"
                        className={roomControl}
                        disabled
                        aria-describedby="classroom-media-help"
                    >
                        <StudyIcon name="mic" className="size-4" />
                        <span>Mute</span>
                    </button>
                    <button
                        type="button"
                        className={roomControl}
                        disabled
                        aria-describedby="classroom-media-help"
                    >
                        <StudyIcon name="monitor" className="size-4" />
                        <span>Share screen</span>
                    </button>
                    {room?.questionsUrl ? (
                        <SessionQuestionsButton url={room.questionsUrl} title={room.title} className={roomControl}>
                            <StudyIcon name="chat" className="size-4" />
                            <span>Questions</span>
                        </SessionQuestionsButton>
                    ) : (
                        <button type="button" className={roomControl} disabled>
                            <StudyIcon name="chat" className="size-4" />
                            <span>Questions</span>
                        </button>
                    )}
                    <button
                        type="button"
                        className={roomControl}
                        disabled
                        aria-describedby="classroom-media-help"
                    >
                        <StudyIcon name="camera" className="size-4" />
                        <span>Record</span>
                    </button>
                    <span id="classroom-media-help" className="ml-auto text-[11.5px] text-ink-300">
                        {room?.meeting?.embeddable
                            ? `Media controls live inside the ${room.meeting.label} room.`
                            : 'Media controls unavailable: join a provider meeting to take part.'}
                    </span>
                </div>
            </div>
        </Card>
    );
}
