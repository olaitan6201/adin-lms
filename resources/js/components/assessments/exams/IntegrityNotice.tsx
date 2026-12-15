import type { IntegrityPolicy } from '@/types/student/exams';
import { FullscreenNotice } from './FullscreenNotice';
import type { ExamLockdown } from './useExamLockdown';

const VISIBILITY_NOTE = 'This exam records when the page becomes hidden. Your lecturer reviews the context; a signal never changes your mark.';
const TAB_NOTE = 'Switching away from this paper is recorded too. Losing the window to another application is noted, and only a hidden page is counted against the limit.';
const COPY_NOTE = 'Copying from this paper is disabled in supported browsers while the attempt is open, and every attempt to copy is recorded.';
const PRINT_NOTE = 'Printing is stopped wherever the browser lets this page stop it, and a print attempt is recorded.';
const TOOLS_NOTE = 'The keys that open developer tools are recorded. A recorded key press is not proof that any tool was used.';
const CAVEAT_NOTE = 'What this page enforces, it enforces inside this browser tab: it cannot see other applications, another device, or who is sitting at the keyboard.';
const UNCONFIRMED_NOTE = 'Delivery of an observation this page made could not be confirmed. This does not affect your mark.';

/**
 * What the hall does while this candidate sits, in the candidate's own words.
 *
 * A line is printed only for a switch the page genuinely honours, and the caveat says what no browser page can
 * see. Nothing here promises an enforcement the attempt's own policy did not switch on.
 */
export function IntegrityNotice({ policy, lockdown }: {
    policy: IntegrityPolicy;
    lockdown: ExamLockdown;
}) {
    return (
        <aside
            aria-label="Exam conditions"
            className="space-y-2 rounded-md bg-muted p-4 text-sm"
        >
            <h2 className="font-semibold">Exam conditions</h2>
            {policy.observe_visibility && (
                <p>{VISIBILITY_NOTE}</p>
            )}
            {policy.block_tab_switching && (
                <p>{TAB_NOTE}</p>
            )}
            <FullscreenNotice
                gate={lockdown.fullscreen}
                onAsk={lockdown.askFullscreen}
            />
            {policy.prevent_copy && (
                <p>{COPY_NOTE}</p>
            )}
            {policy.prevent_print && (
                <p>{PRINT_NOTE}</p>
            )}
            {policy.block_devtools && (
                <p>{TOOLS_NOTE}</p>
            )}
            {policy.auto_submit_on_breach && policy.max_violations > 0 && (
                <p>{`After ${policy.max_violations} recorded signals this paper ends on its own.`}</p>
            )}
            <p>{CAVEAT_NOTE}</p>
            {lockdown.unconfirmed && (
                <p role="status">{UNCONFIRMED_NOTE}</p>
            )}
        </aside>
    );
}
