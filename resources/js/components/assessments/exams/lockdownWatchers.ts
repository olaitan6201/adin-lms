import type { Dispatch, RefObject, SetStateAction } from 'react';
import type { IntegritySignal } from '@/types/student/exams';

/** One observation this page made, handed to the delivery that owns its receipt. */
export type Reporter = (signal: IntegritySignal) => void;

/** What the full-screen condition of this paper looks like to the candidate right now. */
export type FullscreenGate = 'not_required' | 'waiting' | 'engaged' | 'left' | 'refused';

/**
 * The full-screen condition: what it looks like now, and the exit the hall asked to be told about.
 *
 * A browser only grants full screen from something the candidate did, so this watches rather than demands —
 * the request itself belongs to the control in the notice.
 */
export function watchFullscreen(
    shell: RefObject<HTMLElement | null>,
    report: Reporter,
    setFullscreen: Dispatch<SetStateAction<FullscreenGate>>,
    shift: () => void,
): () => void {
    let engaged = document.fullscreenElement !== null;
    setFullscreen(engaged ? 'engaged' : 'waiting');

    const changed = () => {
        shift();
        const next = document.fullscreenElement !== null && document.fullscreenElement === shell.current;
        setFullscreen(next ? 'engaged' : 'left');
        if (engaged && !next) {
            report('exam.fullscreen_exit');
        }

        engaged = next;
    };

    document.addEventListener('fullscreenchange', changed);

    return () => {
        document.removeEventListener('fullscreenchange', changed);
    };
}

/**
 * The lost-focus condition.
 *
 * The same blur is what a fullscreen change produces and what the visibility channel already reports for a
 * hidden tab, so a strike is only raised when the document itself has really lost the focus and kept losing it.
 */
export function watchBlur(report: Reporter, inGrace: () => boolean, settleMs: number): () => void {
    let timer: number | undefined;

    const blurred = () => {
        if (document.hidden || inGrace() || timer !== undefined) {
            return;
        }

        timer = window.setTimeout(() => {
            timer = undefined;
            if (!document.hasFocus() && !document.hidden) {
                report('exam.window_blur');
            }
        }, settleMs);
    };

    window.addEventListener('blur', blurred);

    return () => {
        window.clearTimeout(timer);
        window.removeEventListener('blur', blurred);
    };
}

/**
 * Copying is stopped where a browser lets it be stopped, and each gesture is reported.
 *
 * A right click, a menu copy and a keyboard copy are one departure from the paper's rules, so they share the
 * receipt the delivery already holds while it is outstanding instead of each minting a row of its own.
 */
export function watchCopying(shell: HTMLElement, report: Reporter): () => void {
    const suppress = (event: Event) => {
        event.preventDefault();
        report('exam.copy_attempt');
    };

    shell.addEventListener('copy', suppress);
    shell.addEventListener('cut', suppress);
    shell.addEventListener('contextmenu', suppress);

    return () => {
        shell.removeEventListener('copy', suppress);
        shell.removeEventListener('cut', suppress);
        shell.removeEventListener('contextmenu', suppress);
    };
}

/** The print dialog the browser opens on its own, which is the only print a page is ever told about. */
export function watchPrinting(report: Reporter): () => void {
    const noted = () => {
        report('exam.print_attempt');
    };

    window.addEventListener('beforeprint', noted);

    return () => {
        window.removeEventListener('beforeprint', noted);
    };
}

/**
 * The keys that reach for the print dialog and the tools panel.
 *
 * Stopping the print shortcut is best effort — the browser's own menu still opens the dialog, and the
 * `beforeprint` listener above records that. The tools keys are recorded and left alone: a page that swallows
 * F12 proves nothing about what the candidate then did.
 */
export function watchShortcuts(report: Reporter, prints: boolean, tools: boolean): () => void {
    const pressed = (event: KeyboardEvent) => {
        if (prints && opensPrintDialog(event)) {
            event.preventDefault();
            report('exam.print_attempt');
            return;
        }

        if (tools && opensTools(event)) {
            report('exam.devtools_open');
        }
    };

    window.addEventListener('keydown', pressed);

    return () => {
        window.removeEventListener('keydown', pressed);
    };
}

function opensPrintDialog(event: KeyboardEvent): boolean {
    return (event.ctrlKey || event.metaKey) && !event.shiftKey && event.key.toLowerCase() === 'p';
}

function opensTools(event: KeyboardEvent): boolean {
    if (event.key === 'F12') {
        return true;
    }

    return (event.ctrlKey || event.metaKey) && event.shiftKey && ['i', 'j', 'c'].includes(event.key.toLowerCase());
}
