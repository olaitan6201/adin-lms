import type { Room } from '@/types/learning/study';
import { Card } from '@/components/ui/layout/Card';
import { StudyIcon } from '@/components/learning/Parts';

const previewControl = 'btn btn-sm border-white/10 bg-white/10 text-white disabled:opacity-100';

export function LiveRoom({ room }: { room: Room }) {
    return (
        <Card
            title="Live room preview"
            subtitle="Presenter, elapsed time and the attendance marked for the class in session"
        >
            <div className="overflow-hidden rounded-xl border border-ink-200 bg-ink-900">
                <div className="flex items-center justify-between gap-3 border-b border-white/10 px-4 py-2.5">
                    <div className="flex items-center gap-2">
                        <span className="h-2.5 w-2.5 rounded-full bg-rose-500" />
                        <span className="text-[12.5px] font-medium text-white">{room.title}</span>
                    </div>
                    <span className="font-mono text-[12px] text-ink-300">{room.elapsed}</span>
                </div>
                <div className="grid grid-cols-1 gap-3 p-4 md:grid-cols-3">
                    <div className="md:col-span-2">
                        <div className="grid-paper flex aspect-video items-center justify-center rounded-lg bg-ink-800">
                            <div className="text-center">
                                <div className="mx-auto flex h-12 w-12 items-center justify-center rounded-xl bg-white/10 text-white">
                                    <StudyIcon name="monitor" className="w-6 h-6" />
                                </div>
                                <p className="mt-3 text-[13px] font-medium text-white">{room.presenter}</p>
                                {room.slide && (
                                    <p className="mt-1 text-[11.5px] text-ink-400">{room.slide}</p>
                                )}
                            </div>
                        </div>
                    </div>
                    <div className="flex flex-col gap-3">
                        {(room.dividendQuestion || room.eliminationQuestion) && (
                            <div className="learning-room-panel rounded-lg p-3">
                                <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">Questions</p>
                                <ul className="mt-2 space-y-2">
                                    {[room.dividendQuestion, room.eliminationQuestion].filter(Boolean).map((question) => (
                                        <li
                                            key={question}
                                            className="learning-room-panel rounded-md p-2 text-[12px] leading-relaxed text-ink-200"
                                        >
                                            {question}
                                        </li>
                                    ))}
                                </ul>
                            </div>
                        )}
                        <div className="learning-room-panel rounded-lg p-3">
                            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">Present</p>
                            <p className="mt-1 text-lg font-semibold text-white tnum">{room.joined}</p>
                            <p className="mt-0.5 text-[11.5px] text-ink-400">{room.enrolled}</p>
                        </div>
                    </div>
                </div>
                <div className="flex flex-wrap items-center gap-2 border-t border-white/10 px-4 py-2.5">
                    <button
                        disabled
                        type="button"
                        className={previewControl}
                    >
                        <StudyIcon name="mic" className="w-4 h-4" />
                        <span>Mute</span>
                    </button>
                    <button
                        disabled
                        type="button"
                        className={previewControl}
                    >
                        <StudyIcon name="monitor" className="w-4 h-4" />
                        <span>Share screen</span>
                    </button>
                    <button
                        disabled
                        type="button"
                        className={previewControl}
                    >
                        <StudyIcon name="chat" className="w-4 h-4" />
                        <span>Questions</span>
                    </button>
                    <button
                        disabled
                        type="button"
                        className={previewControl}
                    >
                        <StudyIcon name="camera" className="w-4 h-4" />
                        <span>Record</span>
                    </button>
                    <span className="ml-auto text-[11.5px] text-ink-400">
                        Room controls stay inactive here: conferencing runs on the class's own meeting link
                    </span>
                </div>
            </div>
        </Card>
    );
}
