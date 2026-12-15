import { Button } from '@/components/ui/button';
import type { CaptureStatus } from './snapshotCapture';
import type { ExamSnapshots } from './useExamSnapshots';
import type { SnapshotSettings } from '@/types/assessments/proctoring';

/** What this page's own camera is doing, said without asking the candidate to look at anything. */
const statusCopy: Record<CaptureStatus, string> = {
    waiting: 'The camera is off until you allow it. Nothing has been taken from this device yet.',
    recording: 'The camera opens for the moment a frame is taken and closes again before the next one.',
    denied: 'You did not allow the camera. Keep answering — this paper stays open to you either way.',
    absent: 'This browser or device cannot hand this paper a camera. Keep answering; it is not held against you.',
    blocked: 'The hall has stopped taking frames from this paper. Nothing you do here caused that.',
};

/** What a reader at the invigilation desk has instead of frames, which is the honest answer to a refusal. */
const NOTHING_NOTE = 'Your invigilator sees that no frames came from this device, beside the browser conditions above. '
    + 'That gap is a fact about the device, not a judgement about you.';

const UNDELIVERED_NOTE = 'A frame this page sent could not be confirmed with the hall. This does not affect your mark.';

/** The control a candidate has, offered only while there is something a gesture can change. */
const controlCopy: Partial<Record<CaptureStatus, string>> = {
    waiting: 'Allow the camera',
    denied: 'Try the camera again',
    absent: 'Try the camera again',
};

/** The hall's own interval, in the length the number actually reads as. */
function everyWords(seconds: number): string {
    if (seconds < 60) {
        return `every ${seconds} seconds`;
    }

    const minutes = Math.round(seconds / 60);

    return minutes === 1 ? 'every minute' : `every ${minutes} minutes`;
}

/**
 * The camera condition, told to the candidate before the camera runs.
 *
 * Every number is the hall's own: the interval and the retention are read from `snapshot`, so the sentence a
 * candidate accepts is the schedule this sitting keeps. Nothing is asked that the paper depends on — a refusal
 * costs no mark, blocks no question and ends nothing, and the candidate is never shown a frame of themselves.
 */
export function SnapshotNotice({ settings, capture }: {
    settings: SnapshotSettings;
    capture: ExamSnapshots;
}) {
    if (!settings.armed) {
        return null;
    }

    const label = controlCopy[capture.status];
    const silent = capture.status === 'denied' || capture.status === 'absent';
    const plural = capture.frames === 1 ? 'frame' : 'frames';

    return (
        <section
            aria-label="Camera frames"
            className="space-y-2 border-t pt-2"
        >
            <h3 className="font-semibold">Camera frames</h3>
            <p>
                {`This exam takes one still picture from your camera ${everyWords(settings.intervalSeconds)} while you sit it, `
                    + 'beginning when you allow it.'}
            </p>
            <p>
                {`Each picture is kept for ${settings.retentionDays} days and then deleted. Only a lecturer marking this paper `
                    + 'may open one, and they see the picture and the time it was taken: no programme compares, scores or judges it.'}
            </p>
            <p role="status">{statusCopy[capture.status]}</p>
            {silent && <p>{NOTHING_NOTE}</p>}
            {capture.frames > 0 && (
                <p role="status">{`The hall has stored ${capture.frames} ${plural} from this page.`}</p>
            )}
            {capture.unconfirmed && (
                <p role="status">{UNDELIVERED_NOTE}</p>
            )}
            {label && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={capture.allow}
                >
                    {label}
                </Button>
            )}
        </section>
    );
}
