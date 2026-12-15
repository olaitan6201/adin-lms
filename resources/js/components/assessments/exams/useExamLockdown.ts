import { useCallback, useEffect, useState } from 'react';
import type { RefObject } from 'react';
import { openSignals } from './integritySignals';
import { observeVisibility } from './observeVisibility';
import { watchBlur, watchCopying, watchFullscreen, watchPrinting, watchShortcuts } from './lockdownWatchers';
import type { FullscreenGate, Reporter } from './lockdownWatchers';
import type { IntegrityPolicy, IntegritySignal } from '@/types/student/exams';

/** A fullscreen change blurs and refocuses the window in most engines; that shuffle is not a departure. */
const fullscreenGraceMs = 1000;

/** How long the page waits before it treats a lost focus as another application taking the candidate away. */
const blurSettleMs = 250;

export type ExamLockdown = {
    /** A signal this page could not settle with the hall. */
    unconfirmed: boolean;
    /** The hall answered that this attempt is closed, so the page has stopped watching. */
    ended: boolean;
    fullscreen: FullscreenGate;
    askFullscreen: () => void;
};

/**
 * The conditions this sitting runs under, honoured by the page that states them.
 *
 * Each switch stands on its own and only while the attempt is live. What the page never does is decide
 * anything: it reports what it saw, and the hall counts, charges and closes.
 */
export function useExamLockdown({ attempt, active, policy, shell }: {
    attempt: string;
    active: boolean;
    policy: IntegrityPolicy;
    shell: RefObject<HTMLElement | null>;
}): ExamLockdown {
    const [unconfirmed, setUnconfirmed] = useState(false);
    const [ended, setEnded] = useState(false);
    const [fullscreen, setFullscreen] = useState<FullscreenGate>('not_required');

    const askFullscreen = useCallback(() => {
        const element = shell.current;
        if (!element || !document.fullscreenEnabled) {
            setFullscreen('refused');
            return;
        }

        // A denied or rejected request arrives as a rejection, and an unhandled one would strand the paper.
        element.requestFullscreen().catch(() => {
            setFullscreen('refused');
        });
    }, [shell]);

    useEffect(() => {
        if (!active || ended || !monitored(policy)) {
            return;
        }

        const signals = openSignals(attempt, () => setUnconfirmed(true), () => setEnded(true));
        const report: Reporter = (signal: IntegritySignal) => {
            signals.report(signal);
        };
        let shifted = Date.now();
        const stop: Array<() => void> = [];

        if (policy.observe_visibility || policy.block_tab_switching) {
            stop.push(observeVisibility(signals));
        }

        if (policy.require_fullscreen) {
            stop.push(watchFullscreen(shell, report, setFullscreen, () => {
                shifted = Date.now();
            }));
        }

        if (policy.block_tab_switching) {
            stop.push(watchBlur(report, () => Date.now() - shifted < fullscreenGraceMs, blurSettleMs));
        }

        if (policy.prevent_copy && shell.current) {
            stop.push(watchCopying(shell.current, report));
        }

        if (policy.prevent_print) {
            stop.push(watchPrinting(report));
        }

        if (policy.prevent_print || policy.block_devtools) {
            stop.push(watchShortcuts(report, policy.prevent_print, policy.block_devtools));
        }

        return () => {
            signals.stop();
            for (const off of stop) {
                off();
            }
        };
    }, [
        active,
        ended,
        attempt,
        policy,
        shell,
        policy.observe_visibility,
        policy.require_fullscreen,
        policy.block_tab_switching,
        policy.prevent_copy,
        policy.prevent_print,
        policy.block_devtools,
    ]);

    return { unconfirmed, ended, fullscreen, askFullscreen };
}

/** Whether the hall switched on anything this page is able to act on at all. */
function monitored(policy: IntegrityPolicy): boolean {
    return policy.observe_visibility
        || policy.block_tab_switching
        || policy.require_fullscreen
        || policy.prevent_copy
        || policy.prevent_print
        || policy.block_devtools;
}
