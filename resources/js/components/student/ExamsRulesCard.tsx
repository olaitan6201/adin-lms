import { Form } from '@inertiajs/react';
import { toast } from '@/components/ui/feedback/Toaster';
import type { StudentExamHall } from '@/types/student/exams';

type Switch = 'fullscreen' | 'tabs' | 'hidden' | 'camera' | 'copy' | 'print' | 'devtools';

/** The conditions the hall can raise, in the order a candidate should hear them, each in the candidate's own words. */
const SWITCHES: { flag: Switch; says: string }[] = [
    { flag: 'fullscreen', says: 'The paper will not open until your browser is in full screen, and leaving full screen while it runs is recorded.' },
    { flag: 'tabs', says: 'Switching to another tab or window is recorded as a breach.' },
    { flag: 'hidden', says: 'The hall records every moment this page is hidden.' },
    { flag: 'camera', says: 'A still camera frame is kept while you sit, only after you allow the camera on the paper, and declining it costs you no mark.' },
    { flag: 'copy', says: 'Copying from the paper is disabled while the paper is open.' },
    { flag: 'print', says: 'Printing the paper is blocked.' },
    { flag: 'devtools', says: 'Opening the browser tools is recorded as a breach.' },
];

/** Named so the reader knows what the hall cannot possibly know, instead of being left to assume it does. */
const UNSEEN = 'No page can tell the hall what happens on another device or beside your screen.';

/** Said first, because it changes how the paper is opened at all, and it is the hall's refusal that enforces it. */
const SEB_LINE = 'This paper is sat in Safe Exam Browser — a browser locked to this sitting’s own configuration '
    + 'file, started from the hall rather than from an ordinary browser. The hall gives no attempt to a client '
    + 'whose key the sitting does not list.';

/** The count a paper is charged to, and what reaching it costs. A hall with no threshold promises nothing. */
function charges(hall: StudentExamHall): string[] {
    if (hall.limit < 1) {
        return [];
    }

    const lines = [`Your paper is charged up to ${hall.limit} recorded breaches.`];

    if (hall.auto_end) {
        lines.push('Reaching that number submits the paper for you and flags it for review.');
    }

    return lines;
}

/** Everything worth reading about one sitting: empty for a paper that watches nothing at all. */
function stated(hall: StudentExamHall): string[] {
    const raised = SWITCHES.filter((item) => hall[item.flag]).map((item) => item.says);
    const costs = charges(hall);

    if (hall.seb?.required === true) {
        raised.unshift(SEB_LINE);
    }

    if (raised.length === 0 && costs.length === 0) {
        return [];
    }

    return [...raised, ...costs, UNSEEN];
}

/** What the sitting hands a candidate so the browser can be started at all, in the order they are needed. */
function doors(hall: StudentExamHall): { says: string; href: string; file?: boolean }[] {
    const seb = hall.seb;

    if (!seb) {
        return [];
    }

    return [
        { says: 'Open in Safe Exam Browser', href: seb.launchUrl },
        { says: 'Download the settings', href: seb.configUrl, file: true },
        { says: 'Get Safe Exam Browser', href: seb.helpUrl },
    ];
}

type HallResponse = {
    status: number;
    data: string | Record<string, unknown>;
};

/** The sentence the hall refused with, or the absence word: the page claims no reason the server did not give. */
function refusalText(response: HallResponse): string {
    const data = response.data;

    if (typeof data !== 'object' || data === null || typeof data.message !== 'string' || data.message === '') {
        return 'The hall did not record your acceptance. Reload to see its current state.';
    }

    return data.message;
}

type Props = {
    hall: StudentExamHall;
    acknowledgeUrl: string | null;
    accepted: boolean;
    onAccepted: () => void;
    title: string;
};

/**
 * The conditions one paper runs under, read where the learner is about to sit it.
 *
 * The list is the hall's own normalised policy, so accepting here is accepting what the paper will enforce.
 * Nothing is pre-decided from these switches: `Sit now` still asks the server, and the server still refuses a
 * paper whose rules were not read. An accepted paper answers 204 and re-pressing is a no-op, so this control
 * can be honest about only one thing — that this page saw the acceptance, which its owner holds.
 */
export function ExamsRulesCard({ hall, acknowledgeUrl, accepted, onAccepted, title }: Props) {
    const conditions = stated(hall);
    const entries = doors(hall);

    /**
     * Record what the acknowledge endpoint answered.
     *
     * A success there is a 204 with no page, and Inertia reports a response that carries no page through the
     * exception channel rather than the success one, so the status is the only thing that separates an
     * acceptance from a refusal. Returning false keeps Inertia from raising its own panel over a reply the
     * hall never wrote a body for.
     */
    function answered(response: HallResponse): boolean {
        if (response.status >= 400) {
            toast(refusalText(response), 'rose');

            return false;
        }

        onAccepted();
        toast('You have read and accepted the conditions for this paper.');

        return false;
    }

    if (acknowledgeUrl === null || conditions.length === 0) {
        return null;
    }

    return (
        <section
            aria-label={`Conditions for ${title}`}
            className="w-full max-w-[19rem] rounded-lg border border-ink-100 bg-ink-50/70 px-3 py-2"
        >
            <h4 className="text-[12px] font-semibold text-ink-800">Conditions for this paper</h4>
            <ul className="mt-1.5 space-y-1 text-[11.5px] text-ink-600">
                {conditions.map((line) => (
                    <li key={line} className="flex gap-1.5">
                        <span aria-hidden="true">·</span>
                        <span>{line}</span>
                    </li>
                ))}
            </ul>
            {entries.length > 0 && (
                <p className="mt-1.5 flex flex-wrap gap-1.5">
                    {entries.map((door) => (
                        <a
                            key={door.href}
                            className="btn btn-outline btn-sm"
                            href={door.href}
                            download={door.file || undefined}
                        >
                            {door.says}
                        </a>
                    ))}
                </p>
            )}
            <Form
                action={acknowledgeUrl}
                method="post"
                className="mt-2.5"
                onHttpException={answered}
                options={{ preserveScroll: true }}
            >
                {({ processing }) => (
                    <button
                        type="submit"
                        className="btn btn-outline btn-sm"
                        disabled={processing || accepted}
                        aria-label={`${accepted ? 'Conditions accepted' : 'Accept the conditions'} — ${title}`}
                    >
                        {accepted ? 'Accepted on this visit' : 'Accept these conditions'}
                    </button>
                )}
            </Form>
        </section>
    );
}
