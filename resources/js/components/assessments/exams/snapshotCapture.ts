import type { SnapshotSettings } from '@/types/assessments/proctoring';

/**
 * One frame of the candidate's camera, taken and put on the wire, then forgotten.
 *
 * The camera is never left running: each capture opens it, draws one frame and stops the tracks. The delivery
 * keeps the restraint the signal channel has — one request in flight, a frame dropped rather than queued, and a
 * stop the moment the hall declines another. Nothing here is scored, judged or kept on this device.
 */

/** What the candidate's page can say about its own camera, in the words the notice prints. */
export type CaptureStatus = 'waiting' | 'recording' | 'denied' | 'absent' | 'blocked';

/** A captured frame, or the reason this tick has none: refused, unreachable, or nothing to encode. */
export type FrameResult = { status: 'frame'; frame: Blob } | { status: 'denied' | 'absent' | 'skipped' };

/** What a send ended as, read back to the candidate as a status rather than a count of anything. */
export type FrameSink = { stored: () => void; lost: () => void; refused: () => void };

export type FrameSender = { send: (frame: Blob) => void; stop: () => void };

/** Long enough for a marker to read a frame, short enough to stay inside the hall's own size door. */
const maxEdge = 640;
const quality = 0.7;

/** A camera that has not drawn a frame by now is not going to, and the paper must not wait on it. */
const settleMs = 4000;
const decodeGraceMs = 250;

/** Consecutive ticks the hall never accepted before this page stops asking instead of hammering a closed door. */
const lostBudget = 3;

function xsrfToken(): string {
    return decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');
}

/** The camera has drawn something, or the wait for it is over; either way the capture is finished. */
function framed(video: HTMLVideoElement): Promise<boolean> {
    return new Promise((resolve) => {
        let settled = false;
        const finish = (ready: boolean) => {
            if (!settled) {
                settled = true;
                window.clearTimeout(timer);
                resolve(ready);
            }
        };
        const timer = window.setTimeout(() => finish(video.videoWidth > 0), settleMs);

        video.onloadeddata = () => {
            void video.play().catch(() => finish(false));
            if (typeof video.requestVideoFrameCallback === 'function') {
                video.requestVideoFrameCallback(() => finish(true));
                return;
            }

            window.setTimeout(() => finish(true), decodeGraceMs);
        };
        video.onerror = () => finish(false);
    });
}

function encode(canvas: HTMLCanvasElement): Promise<Blob | null> {
    return new Promise((resolve) => {
        canvas.toBlob((blob) => resolve(blob), 'image/jpeg', quality);
    });
}

/** One still of the front camera, with the stream stopped before the promise settles. */
export async function grabFrame(): Promise<FrameResult> {
    if (!navigator.mediaDevices?.getUserMedia) {
        return { status: 'absent' };
    }

    let stream: MediaStream;
    try {
        stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'user' } });
    } catch (reason) {
        // A refusal the candidate made reads differently from a device this page cannot reach at all.
        const denied = reason instanceof DOMException && reason.name === 'NotAllowedError';

        return { status: denied ? 'denied' : 'absent' };
    }

    const video = document.createElement('video');
    video.muted = true;
    video.setAttribute('playsinline', '');
    video.srcObject = stream;
    try {
        if (!await framed(video) || video.videoWidth === 0) {
            return { status: 'absent' };
        }

        const scale = Math.min(1, maxEdge / video.videoWidth);
        const canvas = document.createElement('canvas');
        canvas.width = Math.round(video.videoWidth * scale);
        canvas.height = Math.round(video.videoHeight * scale);
        const surface = canvas.getContext('2d');
        if (!surface) {
            return { status: 'absent' };
        }

        surface.drawImage(video, 0, 0, canvas.width, canvas.height);
        const frame = await encode(canvas);
        if (!frame) {
            return { status: 'skipped' };
        }

        return { status: 'frame', frame };
    } finally {
        for (const track of stream.getTracks()) {
            track.stop();
        }

        video.srcObject = null;
        video.onloadeddata = null;
        video.onerror = null;
    }
}

async function post(settings: SnapshotSettings, frame: Blob): Promise<Response> {
    const body = new FormData();
    body.append('frame', frame, 'frame.jpg');

    return fetch(settings.uploadUrl, {
        method: 'POST',
        redirect: 'error',
        signal: AbortSignal.timeout(15_000),
        headers: { Accept: 'application/json', 'X-XSRF-TOKEN': xsrfToken() },
        body,
    });
}

/** A 4xx the page cannot answer by waiting: the hall has said no to frames for this sitting. */
function refused(status: number): boolean {
    return status >= 400 && status < 500 && ![408, 429].includes(status);
}

/**
 * The frames this sitting asked for, one on the wire at a time.
 *
 * A frame ready while another is still unsent is dropped — the hall wants a rhythm, not a late burst — and a
 * refusal the candidate cannot fix ends the delivery, because sending again would buy the same answer.
 */
export function openFrameSender(settings: SnapshotSettings, sink: FrameSink): FrameSender {
    let stopped = false;
    let inFlight = false;
    let lost = 0;

    const deliver = async (frame: Blob) => {
        inFlight = true;
        try {
            const response = await post(settings, frame);
            if (stopped) {
                return;
            }

            if (response.ok) {
                lost = 0;
                sink.stored();
                return;
            }

            if (refused(response.status)) {
                stopped = true;
                sink.refused();
                return;
            }

            lost += 1;
            sink.lost();
            if (lost >= lostBudget) {
                stopped = true;
                sink.refused();
            }
        } catch {
            if (!stopped) {
                lost += 1;
                sink.lost();
            }
        } finally {
            inFlight = false;
        }
    };

    return {
        send: (frame) => {
            if (stopped || inFlight || !navigator.onLine) {
                return;
            }

            void deliver(frame);
        },
        stop: () => {
            stopped = true;
        },
    };
}
