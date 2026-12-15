import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { Post } from '@/components/assessments/Post';
import type { IntegrityDeskPolicy } from '@/types/assessments/proctoring';

/** Every condition the hall can run, in the names the policy is stored under. */
type Flag =
    | 'observe_visibility'
    | 'record_snapshots'
    | 'require_fullscreen'
    | 'block_tab_switching'
    | 'prevent_copy'
    | 'prevent_print'
    | 'block_devtools'
    | 'auto_submit_on_breach';

/** What the hall writes down while a paper runs, as opposed to what it stops or charges for. */
const RECORDS: Flag[] = ['observe_visibility', 'record_snapshots'];

/** Full-screen entry sits here because the paper is refused until it is engaged, not because it is recorded. */
const ENFORCED: Flag[] = [
    'require_fullscreen',
    'block_tab_switching',
    'prevent_copy',
    'prevent_print',
    'block_devtools',
];

const LABELS: Record<Flag, string> = {
    observe_visibility: 'Record every moment the paper leaves the screen',
    record_snapshots: 'Keep a still camera frame from each candidate while their paper runs',
    require_fullscreen: 'Refuse to open the paper until it is running full screen',
    block_tab_switching: 'Charge a switch to another tab or window as a breach',
    prevent_copy: 'Block copying text out of the paper while it is open',
    prevent_print: 'Block printing the paper',
    block_devtools: 'Charge opening the browser tools as a breach',
    auto_submit_on_breach: 'Submit the paper and flag it for review when the count is reached',
};

const NAMES: Record<Flag, string> = {
    observe_visibility: 'page visibility',
    record_snapshots: 'camera frames',
    require_fullscreen: 'full-screen entry',
    block_tab_switching: 'tab switching',
    prevent_copy: 'copying',
    prevent_print: 'printing',
    block_devtools: 'browser tools',
    auto_submit_on_breach: 'automatic submission at the threshold',
};

const CAMERA_NOTE = 'The candidate is told the interval and the retention, and a camera runs only after they '
    + 'allow it. Declining is recorded as a gap on this page and costs the candidate no mark.';

/** The one sentence a lecturer needs beside the block list: what a page can and cannot know. */
const LIMITS = 'A page cannot see another device, a second monitor or a person beside the screen, and none of '
    + 'these conditions verifies identity. What the hall cannot block, it records and charges.';

/** The input's own ceiling. The server clamps the stored value to `Examination::MAX_VIOLATIONS` regardless. */
const MAX_CHARGES = 50;

/** One checkbox per condition, each carrying its own off answer beside it. */
function Fields({ flags, policy }: { flags: Flag[]; policy: IntegrityDeskPolicy }) {
    return (
        <>
            {flags.map((flag) => (
                <Label
                    key={flag}
                    className="flex items-start gap-3 leading-normal"
                >
                    {/* An unchecked box sends nothing, so the off answer has to travel beside it. */}
                    <input
                        type="hidden"
                        name={flag}
                        value="0"
                    />
                    <Checkbox
                        name={flag}
                        value="1"
                        defaultChecked={policy[flag]}
                        className="mt-0.5"
                    />
                    {LABELS[flag]}
                </Label>
            ))}
        </>
    );
}

/** "camera frames, page visibility" — or the absence word, so a cleared desk never reads as a missing line. */
function read(flags: Flag[], policy: IntegrityDeskPolicy): string {
    const raised = flags.filter((flag) => policy[flag]).map((flag) => NAMES[flag]);

    return raised.length === 0 ? 'nothing' : raised.join(', ');
}

type Props = {
    policy: IntegrityDeskPolicy;
    locked: boolean;
    url: string;
};

/**
 * Every condition a sitting can run under, set before its first attempt.
 *
 * The desk posts the whole schedule each time, and a control it does not show would still keep whatever a
 * previous save left in it — so the switches are listed here in full rather than a chosen few. Once an
 * attempt exists the policy is fixed for that sitting, and this panel only reports it.
 */
export function ConditionsPanel({ policy, locked, url }: Props) {
    if (locked) {
        return (
            <section className="min-w-0 space-y-3">
                <h2 className="text-xl font-semibold tracking-tight">Conditions in effect</h2>
                <p>An attempt has started. Conditions are now fixed for this exam.</p>
                <p>Records: {read(RECORDS, policy)}.</p>
                <p>Enforced: {read(ENFORCED, policy)}.</p>
                <p>
                    Ends the paper at the threshold: {policy.auto_submit_on_breach ? 'yes' : 'no'} · Charged
                    breaches: {policy.max_violations < 1 ? 'counted, none charged' : policy.max_violations}.
                </p>
                <p className="text-sm text-ink-500">{LIMITS}</p>
            </section>
        );
    }

    return (
        <Post
            url={url}
            button="Save exam conditions"
        >
            <h2 className="font-semibold">Sitting controls</h2>
            <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                <legend className="px-1 text-base font-semibold">What the hall records</legend>
                <Fields
                    flags={RECORDS}
                    policy={policy}
                />
                <p className="text-sm text-ink-500">{CAMERA_NOTE}</p>
            </fieldset>
            <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                <legend className="px-1 text-base font-semibold">What the hall refuses or charges</legend>
                <Fields
                    flags={ENFORCED}
                    policy={policy}
                />
                <p className="text-sm text-ink-500">{LIMITS}</p>
            </fieldset>
            <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                <legend className="px-1 text-base font-semibold">Breach threshold</legend>
                <Label className="flex items-center gap-3 leading-normal">
                    Charged breaches before the hall acts
                    <Input
                        name="max_violations"
                        type="number"
                        className="w-24"
                        min="0"
                        max={String(MAX_CHARGES)}
                        step="1"
                        inputMode="numeric"
                        defaultValue={policy.max_violations}
                    />
                </Label>
                <Fields
                    flags={['auto_submit_on_breach']}
                    policy={policy}
                />
                <p className="text-sm text-ink-500">
                    Zero counts signals without charging the candidate, so a paper whose rules a candidate never
                    read still leaves an invigilator something to read. Reaching the count is a flag for review,
                    never a mark.
                </p>
            </fieldset>
        </Post>
    );
}
