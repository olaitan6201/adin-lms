import type { SebHall } from '@/types/assessments/seb';

/** The condition, said as what the sitting asks rather than what any page has seen. */
const LOCK_LINE = 'This sitting is set to be sat in Safe Exam Browser: a browser started from this sitting’s own '
    + 'configuration file rather than an ordinary browser tab.';

/** What no browser lock covers, because the lock is on the browser. */
const UNSEEN = 'The lock is on the browser, not on the room. Safe Exam Browser does not check who is at the '
    + 'keyboard, and it cannot see another device or a second screen beside this one.';

/** The way out for a paper opened somewhere else, stated without claiming this page knows where it is open. */
const NOT_IN_SEB = 'This page cannot tell which browser it is running in. If it is not Safe Exam Browser, start '
    + 'the paper from SEB instead: pressing start still asks the hall, and the hall gives no attempt to a client '
    + 'whose key this sitting does not list.';

/** What the file is, without claiming either of the two ways the hall can serve it. */
const FILE_NOTE = 'This configuration belongs to this paper alone: it carries the paper’s start address and its '
    + 'lockdown switches. Your institution may seal it to an identity installed on the exam machine, and a sealed '
    + 'file opens nowhere else. Either way it holds nothing that has to stay secret — whoever can open it can read '
    + 'every setting in it.';

/** What releasing the device actually depends on, since this file carries no quit link. */
const FINISH_NOTE = 'Submitting the paper sends it to the hall; it does not unlock this browser by itself. This '
    + 'sitting’s configuration carries no quit link, so the way out is Safe Exam Browser’s own quit control, which '
    + 'your institution may protect with a quit password. Your invigilator can always end the session. Leaving is '
    + 'not required to submit: the paper is already with the hall.';

/**
 * The SEB condition beside the paper it belongs to.
 *
 * Three things, in the order a candidate needs them: what the sitting asks, how to get the paper into SEB from
 * here, and where the client and the file come from. The page never asserts a state it cannot read — it says
 * "if this is not SEB" rather than "SEB was not detected", and starting the paper is still the server's
 * decision, which refuses a client whose key the sitting does not hold.
 */
export function SebNotice({ seb }: { seb: SebHall }) {
    return (
        <section
            aria-label="Safe Exam Browser"
            className="space-y-2 border-t pt-2"
        >
            <h3 className="font-semibold">Safe Exam Browser</h3>
            <p>{LOCK_LINE}</p>
            <p>{NOT_IN_SEB}</p>
            <div className="flex flex-wrap gap-2">
                <a
                    className="btn btn-primary btn-sm"
                    href={seb.launchUrl}
                >
                    Open this paper in Safe Exam Browser
                </a>
                <a
                    className="btn btn-outline btn-sm"
                    href={seb.configUrl}
                    download
                >
                    Download the SEB configuration
                </a>
                <a
                    className="btn btn-ghost btn-sm"
                    href={seb.helpUrl}
                    target="_blank"
                    rel="opener noreferrer"
                >
                    Install Safe Exam Browser
                </a>
            </div>
            <p className="text-[12px] leading-relaxed text-ink-500">{FILE_NOTE}</p>
            <p className="text-[12px] leading-relaxed text-ink-500">{UNSEEN}</p>
        </section>
    );
}

/**
 * What submitting does and does not do to the browser, on a paper the candidate has finished.
 *
 * Driven by the sitting's own `required` flag and nothing else: a sitting that never asked for SEB shows no
 * exit note. The anchor is the paper's own address, so it reloads the finished sitting rather than claiming a
 * release this configuration cannot perform — no `quitURL` is written, and a candidate cannot be handed a
 * control that does not do its label.
 */
export function SebExit({ seb, paperUrl }: { seb?: SebHall; paperUrl: string }) {
    if (seb?.required !== true) {
        return null;
    }

    return (
        <section
            aria-label="After you submit"
            className="space-y-2 border-t pt-2"
        >
            <h3 className="font-semibold">After you submit</h3>
            <p>{FINISH_NOTE}</p>
            <a
                className="btn btn-outline btn-sm"
                href={paperUrl}
            >
                Reload this paper
            </a>
        </section>
    );
}
