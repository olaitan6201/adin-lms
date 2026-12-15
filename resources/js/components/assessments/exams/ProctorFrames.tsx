import { useState } from 'react';
import { Details, Status } from '../RecordDetails';
import { Drawer } from '../Drawer';
import type { IntegrityCandidate, ProctorFrame } from '@/types/assessments/proctoring';

/** What a frame is, said as a fact about the record: a still, a device, an instant. Never what it shows. */
const FRAME_NOTE = 'A still the candidate allowed this page to take. Nothing compared, scored or judged it: '
    + 'read it beside the signals, or read nothing into its absence.';

const ARMED_EMPTY = 'No frames from this device. The candidate may have declined the camera, or had none.';

const UNARMED_EMPTY = 'This sitting does not record camera frames, so there is nothing to read here.';

/** The size the platform wrote, in the unit a desk row reads at a glance. */
function sizeWords(bytes: number): string {
    if (bytes < 1_024) {
        return `${bytes} B`;
    }

    return `${Math.round(bytes / 1_024)} KiB`;
}

/** The capture instant on the reader's clock, or the server's string when it will not be read as a date. */
function stampWords(at: string): string {
    const stamp = new Date(at);
    if (Number.isNaN(stamp.getTime())) {
        return at;
    }

    return stamp.toLocaleString();
}

function frameName(candidate: IntegrityCandidate, frame: ProctorFrame): string {
    return `Camera frame from ${candidate.learner}, attempt ${candidate.ordinal}, taken ${stampWords(frame.at)}`;
}

/** The frame at the size a reader can actually look at, with the record's own facts beside it. */
function FrameViewer({ candidate, frame, close }: {
    candidate: IntegrityCandidate;
    frame: ProctorFrame;
    close: () => void;
}) {
    return (
        <Drawer
            title="Camera frame"
            subtitle={`${candidate.learner} · attempt ${candidate.ordinal}`}
            icon="camera"
            close={close}
        >
            <img
                src={frame.url}
                alt={frameName(candidate, frame)}
                className="w-full rounded-lg border border-ink-100 bg-ink-50"
            />
            <Details
                items={[
                    ['Taken', stampWords(frame.at)],
                    ['Size', sizeWords(frame.bytes)],
                    ['Kept for', 'the retention this sitting stated'],
                ]}
            />
            <p className="text-[13px] leading-relaxed text-ink-600">{FRAME_NOTE}</p>
        </Drawer>
    );
}

/**
 * One candidate's camera frames on the invigilation log.
 *
 * Newest first, because the point of the strip is what the last few minutes looked like. A thumb opens the
 * frame at full size and the time and size are printed beside it, so a reader can say which moment they are
 * looking at; the alt text names the record rather than describing a picture no one has seen yet.
 */
export function ProctorFrames({ candidate, recording }: {
    candidate: IntegrityCandidate;
    recording: boolean;
}) {
    const [open, setOpen] = useState<ProctorFrame | null>(null);
    // The row is typed with the frames the camera half adds; a desk built before that lands has none to print.
    const frames = candidate.snapshots ?? [];

    return (
        <article className="space-y-3 border-t py-4">
            <h3 className="font-semibold">
                {`${candidate.learner} · Attempt ${candidate.ordinal}`}
            </h3>
            <p className="flex flex-wrap items-center gap-2 text-[13px] text-ink-600">
                <Status value={candidate.state} />
                <span>{`${candidate.violations} recorded signal${candidate.violations === 1 ? '' : 's'}`}</span>
                {!candidate.accepted && <span>Conditions were never accepted.</span>}
            </p>
            {frames.length === 0 ? (
                <p role="status" className="text-[13px] text-ink-500">
                    {recording ? ARMED_EMPTY : UNARMED_EMPTY}
                </p>
            ) : (
                <ul className="flex list-none gap-3 overflow-x-auto pb-1">
                    {frames.map((frame) => (
                        <li key={frame.id} className="w-40 shrink-0 space-y-1">
                            <button
                                type="button"
                                className="block w-full overflow-hidden rounded-lg border border-ink-100 bg-ink-50 text-left focus-visible:ring-2 focus-visible:ring-brand-400"
                                onClick={() => setOpen(frame)}
                            >
                                <img
                                    src={frame.url}
                                    alt={frameName(candidate, frame)}
                                    loading="lazy"
                                    className="aspect-[4/3] w-full object-cover"
                                />
                            </button>
                            <p className="text-[11.5px] text-ink-600">
                                <time dateTime={frame.at}>{stampWords(frame.at)}</time>
                            </p>
                            <p className="text-[11.5px] text-ink-400">{sizeWords(frame.bytes)}</p>
                        </li>
                    ))}
                </ul>
            )}
            {open && (
                <FrameViewer
                    candidate={candidate}
                    frame={open}
                    close={() => setOpen(null)}
                />
            )}
        </article>
    );
}
