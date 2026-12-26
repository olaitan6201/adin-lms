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
import type { SebDesk } from '@/types/assessments/seb';
import { CERTIFICATE_NOTE, KEY_FORMAT, KEY_SOURCE, SEB_SCOPE, configFile, held, refusalWords, reported } from './sebConditionsCopy';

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
