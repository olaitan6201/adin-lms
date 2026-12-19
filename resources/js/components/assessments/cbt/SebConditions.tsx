import { Form } from '@inertiajs/react';
import { useState, type ChangeEvent } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Note } from '@/components/ui/feedback/Note';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Card } from '@/components/ui/layout/Card';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Label } from '@/components/ui/label';
import { Textarea } from '@/components/ui/textarea';
import { examKeyLimit, readExamKeys } from '@/types/assessments/seb';
import type { ExamKeyLines, SebDesk } from '@/types/assessments/seb';

/** What the switch is and is not, said to the person who sets it. */
const SEB_SCOPE = 'SEB locks the browser this sitting’s paper opens in. It does not check who is at the '
    + 'keyboard, and it cannot see another device or a second screen in the room.';

/** Where a key comes from, following the official integration material. */
const KEY_SOURCE = 'A key belongs to one SEB build with one set of settings, so every SEB version and platform '
    + 'your candidates sit on needs its own. Read it from SEB’s Exam preferences after SEB has opened the '
    + 'configuration below, and do not save that file again on the way: re-saving changes the key.';

/** What a pasted line has to look like, said once rather than on every rejected line. */
const KEY_FORMAT = 'One key per line: the 64-character hash SEB reports for this sitting, which is a SHA-256 '
    + 'value written out in hexadecimal. Blank lines are spacing and are ignored.';

/** What the sitting's file is, in whichever of its two forms an identity puts it. */
function configFile(sealing: boolean): string {
    if (! sealing) {
        return 'The configuration carries this sitting’s conditions and the hall address it opens on. It carries '
            + 'no quit link, so a candidate is released by Safe Exam Browser’s own quit control, and while this box '
            + 'is empty the file is served plain — so nothing in it is treated as secret.';
    }

    return 'The configuration is sealed to the certificate in this box: each download wraps a fresh key that only a '
        + 'machine holding that certificate’s private key can unwrap. It still carries no quit link, and nothing in '
        + 'it is treated as secret — a candidate who opens it on a registered machine reads every setting in it.';
}

/** What attaching an identity buys and costs, since a seat without the private key cannot open the file. */
const CERTIFICATE_NOTE = 'Paste the public half of an identity whose private key is installed on every machine a '
    + 'candidate sits this paper on. SEB unwraps the configuration with that private key, so a seat without it '
    + 'cannot open the file at all: seal a sitting only after one seat has opened it. Leaving the box empty serves '
    + 'the file plainly, which is the right answer for a hall with no certificate infrastructure.';

function keyWords(count: number): string {
    return `${count} key${count === 1 ? '' : 's'}`;
}

/** The lines a lecturer has to go back to, named so the fix is not a search. */
function lineWords(numbers: number[]): string {
    const listed = numbers.map((line) => line.toString()).join(', ');

    return numbers.length === 1 ? `Line ${listed}` : `Lines ${listed}`;
}

/** What the sitting holds and what this field would write, said as two facts rather than one confident number. */
function reported(seb: SebDesk, lines: ExamKeyLines): string {
    const held = seb.keys.length === 0
        ? 'This sitting holds no key yet, so no SEB client would be let in on it.'
        : `This sitting holds ${keyWords(seb.keys.length)}.`;
    const saved = lines.keys.length === 0
        ? ' An empty field saves no key at all, which turns every SEB client away.'
        : ` This field would save ${keyWords(lines.keys.length)}.`;

    return `${held}${saved} Deleting a line stops accepting that build; the settings inside the file do not change.`;
}

/** The lines that are not keys, and what that costs this save. */
function refusalWords(numbers: number[]): string {
    return `${lineWords(numbers)} ${numbers.length === 1 ? 'is' : 'are'} not a Browser Exam Key, so this field will not save.`;
}

/** What the sitting holds, stated once its rules are fixed and the desk can only read them back. */
function held(seb: SebDesk): string {
    if (! seb.required) {
        return 'This sitting asks for no particular browser, and no key is held against it.';
    }

    const sealed = seb.certificate === null
        ? 'its configuration is served plain'
        : 'its configuration is sealed to the certificate it carries';

    return `This sitting is sat only inside Safe Exam Browser, it accepts ${keyWords(seb.keys.length)}, and ${sealed}.`;
}

/**
 * The sitting's SEB condition: the switch, the keys it accepts, the identity its file is sealed to, and the file
 * its candidates open.
 *
 * The form writes only the SEB fields, because `ExamIntegrityRequest` treats an absent control as no change and
 * leaves the rest of the schedule alone. The keys the sitting already holds seed the field and a save writes
 * exactly what the field holds: a count instead of the list would let an untouched box read as "add nothing"
 * while it cleared every key the sitting had, and nobody can edit what they were never shown. The certificate
 * travels for the same reason — a panel seeded with nothing would clear the seal beside an unrelated save. The
 * malformed-line guard is a courtesy at this end — the server revalidates every line, and a sitting accepts only a
 * key it holds. Nothing here can say whether any candidate is running SEB; that answer lives in the request.
 *
 * Once an attempt exists the server refuses any condition write, so the desk shows what is fixed instead of a
 * save that cannot land. The file stays downloadable either way: the candidates already sitting open exactly that
 * form of it, sealed or plain.
 */
export function SebConditions({ seb, integrityUrl, locked }: {
    seb: SebDesk;
    /** The conditions write these fields travel to — the same endpoint the desk already posts to. */
    integrityUrl: string;
    locked: boolean;
}) {
    const [pasted, setPasted] = useState(seb.keys.join('\n'));
    const [identity, setIdentity] = useState(seb.certificate ?? '');
    const lines = readExamKeys(pasted);
    const refused = lines.malformed.length > 0;
    const overLimit = lines.keys.length > examKeyLimit;
    const sealed = identity.trim() !== '';
    const cleared = seb.certificate !== null && ! sealed;

    function holdKeys(event: ChangeEvent<HTMLTextAreaElement>) {
        setPasted(event.target.value);
    }

    function holdIdentity(event: ChangeEvent<HTMLTextAreaElement>) {
        setIdentity(event.target.value);
    }

    const actions = (
        <a
            className="btn btn-outline btn-sm"
            href={seb.configUrl}
            download
        >
            <Icon name="download" className="h-4 w-4" />
            <span>Download the SEB configuration</span>
        </a>
    );

    if (locked) {
        return (
            <Card
                title="Safe Exam Browser"
                subtitle="An attempt has started, so these conditions are fixed for this sitting"
                actions={actions}
            >
                <p className="text-[13px] leading-relaxed">{held(seb)}</p>
                <p className="text-[12px] leading-relaxed text-ink-500">{SEB_SCOPE}</p>
            </Card>
        );
    }

    return (
        <Card
            title="Safe Exam Browser"
            subtitle="The switch, the keys this sitting accepts, the identity its file is sealed to, and the configuration a candidate opens"
            actions={actions}
        >
            <Form
                action={integrityUrl}
                method="post"
                className="grid gap-4"
                options={{ preserveScroll: true }}
            >
                {({ processing, errors, recentlySuccessful }) => (
                    <FormFeedback errors={errors}>
                        <Label className="flex items-start gap-3 leading-normal">
                            {/* The unchecked box sends nothing on its own, so the off answer travels beside it. */}
                            <input type="hidden" name="require_seb" value="0" />
                            <Checkbox
                                name="require_seb"
                                value="1"
                                defaultChecked={seb.required}
                                className="mt-0.5"
                            />
                            Require Safe Exam Browser for this sitting
                        </Label>
                        <p className="text-[13px] leading-relaxed text-ink-600">{SEB_SCOPE}</p>
                        <div className="grid gap-1.5">
                            <label
                                className="text-[13px] font-medium text-ink-700"
                                htmlFor="seb-browser-exam-keys"
                            >
                                Browser Exam Keys
                            </label>
                            <Textarea
                                id="seb-browser-exam-keys"
                                name="seb_keys"
                                rows={4}
                                value={pasted}
                                placeholder="One key per line"
                                aria-describedby="seb-key-format seb-key-count"
                                onChange={holdKeys}
                            />
                            <p
                                id="seb-key-format"
                                className="text-[12px] leading-relaxed text-ink-500"
                            >
                                {KEY_FORMAT}
                            </p>
                            <p
                                id="seb-key-count"
                                role="status"
                                className="text-[12px] leading-relaxed text-ink-500"
                            >
                                {reported(seb, lines)}
                            </p>
                        </div>
                        <div className="grid gap-1.5">
                            <label
                                className="text-[13px] font-medium text-ink-700"
                                htmlFor="seb-certificate"
                            >
                                Settings certificate (optional)
                            </label>
                            <Textarea
                                id="seb-certificate"
                                name="seb_certificate"
                                rows={4}
                                value={identity}
                                placeholder="-----BEGIN CERTIFICATE-----"
                                spellCheck={false}
                                aria-describedby="seb-certificate-note"
                                onChange={holdIdentity}
                            />
                            <p
                                id="seb-certificate-note"
                                className="text-[12px] leading-relaxed text-ink-500"
                            >
                                {CERTIFICATE_NOTE}
                            </p>
                        </div>
                        {refused && (
                            <Note tone="amber">{refusalWords(lines.malformed)}</Note>
                        )}
                        {overLimit && (
                            <Note tone="amber">{`A sitting holds at most ${examKeyLimit} keys, and this field has ${lines.keys.length}.`}</Note>
                        )}
                        {cleared && (
                            <Note tone="amber">An empty box saves no identity, so this save serves the file plainly and every seat opens it without a private key.</Note>
                        )}
                        <p className="text-[12px] leading-relaxed text-ink-500">{KEY_SOURCE}</p>
                        <p className="text-[12px] leading-relaxed text-ink-500">{configFile(sealed)}</p>
                        <Button
                            type="submit"
                            variant="outline"
                            disabled={processing || refused}
                        >
                            {processing ? 'Saving…' : 'Save the SEB settings'}
                        </Button>
                        <p aria-live="polite">{recentlySuccessful ? 'Saved.' : ''}</p>
                    </FormFeedback>
                )}
            </Form>
        </Card>
    );
}
