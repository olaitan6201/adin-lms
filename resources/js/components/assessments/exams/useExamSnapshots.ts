import { useCallback, useEffect, useState } from 'react';
import { grabFrame, openFrameSender, type CaptureStatus, type FrameSender } from './snapshotCapture';
import type { SnapshotSettings } from '@/types/assessments/proctoring';

/** What the paper page knows about its own camera, and the one control the candidate has over it. */
export type ExamSnapshots = {
    status: CaptureStatus;
    /** Frames the hall answered it stored from this page, so the status says something was received. */
    frames: number;
    /** A frame this page sent whose delivery it could not see settled. */
    unconfirmed: boolean;
    allow: () => void;
};

/**
 * The frame rhythm this sitting asked for, started by the candidate and stopped by everything else.
 *
 * Nothing runs unless the hall armed the sitting, the attempt is live and the candidate pressed the control in
 * the notice: a camera opens only from something a person chose. Each tick takes one frame and stops its tracks
 * before the next, and a tick that lands late because the tab was throttled realigns to the next interval
 * instead of replaying the backlog a hidden page missed. This page decides nothing — the hall counts the
 * frames and says who may read them.
 */
export function useExamSnapshots({ settings, active }: {
    settings: SnapshotSettings;
    active: boolean;
}): ExamSnapshots {
    const [session, setSession] = useState(0);
    const [status, setStatus] = useState<CaptureStatus>('waiting');
    const [frames, setFrames] = useState(0);
    const [unconfirmed, setUnconfirmed] = useState(false);

    /** Every press is a fresh capture session, so a candidate who refused once can change their mind. */
    const allow = useCallback(() => {
        setStatus('waiting');
        setUnconfirmed(false);
        setSession((count) => count + 1);
    }, []);

    useEffect(() => {
        if (!settings.armed || !active || session === 0 || settings.intervalSeconds <= 0) {
            return;
        }

        let live = true;
        let timer = 0;
        let sender: FrameSender | undefined;
        let deadline = Date.now();
        const interval = settings.intervalSeconds * 1000;

        const halt = () => {
            live = false;
            window.clearTimeout(timer);
            sender?.stop();
        };

        const take = async () => {
            const captured = await grabFrame();
            if (!live) {
                return;
            }

            if (captured.status === 'denied' || captured.status === 'absent') {
                setStatus(captured.status);
                halt();
                return;
            }

            if (captured.status === 'frame') {
                sender?.send(captured.frame);
            }
        };

        const tick = () => {
            if (!live) {
                return;
            }

            deadline += interval;
            if (deadline <= Date.now()) {
                deadline = Date.now() + interval;
            }

            timer = window.setTimeout(tick, deadline - Date.now());
            if (!document.hidden) {
                void take();
            }
        };

        sender = openFrameSender(settings, {
            stored: () => {
                if (!live) {
                    return;
                }

                setStatus('recording');
                setFrames((count) => count + 1);
                setUnconfirmed(false);
            },
            lost: () => {
                if (live) {
                    setUnconfirmed(true);
                }
            },
            refused: () => {
                if (!live) {
                    return;
                }

                setStatus('blocked');
                halt();
            },
        });

        tick();

        return () => {
            halt();
        };
    }, [
        settings,
        active,
        session,
        settings.armed,
        settings.intervalSeconds,
        settings.uploadUrl,
    ]);

    return { status, frames, unconfirmed, allow };
}
