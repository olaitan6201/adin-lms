import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { PortalField } from '@/components/forms/PortalForm';
import { DrawerSection } from '../admin/DrawerSection';
import { useCbtAction } from './useCbtAction';
import type { CbtBank, CbtCopiedBank } from '@/types/assessments/cbtDesk';

type Props = {
    /** POST /lecturer/cbt/banks/copy — body `from_bank`, `offering`, `title`; answers `{ bank }`. */
    action: string;
    /** The chosen offering's uuid; it names the course the new bank belongs to. */
    offering: string;
    /** Every bank this lecturer holds, so an earlier term's bank is a legal source. */
    banks: CbtBank[];
    /** Lets the drawer refetch the course's banks, which is where the new one now appears. */
    onCopied: (title: string) => void;
};

function bankLabel(bank: CbtBank): string {
    const questions = `${bank.questions} ${bank.questions === 1 ? 'question' : 'questions'}`;
    const access = bank.access === 'restricted' ? ' · officer-restricted' : '';

    return `${bank.topic} · ${bank.course} · ${questions}${access}`;
}

/**
 * Carries the questions of a bank the lecturer already holds into a new bank on the chosen course, so a
 * course that starts a term without questions can be scheduled from the same drawer. The action answers
 * with JSON, so the draft sitting stays on the page while the copy is made.
 */
export function CopyBankSection({ action, offering, banks, onCopied }: Props) {
    const [source, setSource] = useState('');
    const [title, setTitle] = useState('');
    const [notice, setNotice] = useState('');
    const { busy, error, fields, run } = useCbtAction();
    const titleError = fields.title;
    const alert = error !== '' && error !== titleError ? error : '';
    const ready = source !== '' && title.trim() !== '' && offering !== '' && !busy;

    async function copy() {
        setNotice('');
        const reply = await run<CbtCopiedBank>(action, {
            from_bank: source,
            offering,
            title: title.trim(),
        });

        if (reply === null) {
            return;
        }

        const copied = reply.bank?.title ?? title.trim();
        setNotice(`“${copied}” now belongs to this course. Choose it above to draw on it.`);
        onCopied(copied);
        setTitle('');
    }

    if (banks.length === 0) {
        return null;
    }

    return (
        <DrawerSection title="Copy a bank from a previous bank">
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                Bank to copy
                <NativeSelect
                    value={source}
                    aria-invalid={alert !== '' ? true : undefined}
                    onChange={(event) => setSource(event.target.value)}
                >
                    <NativeSelectOption value="">Choose a bank</NativeSelectOption>
                    {banks.map((bank) => (
                        <NativeSelectOption key={bank.id} value={bank.id}>
                            {bankLabel(bank)}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </Label>
            <PortalField
                label="Name the new bank"
                value={title}
                maxLength={191}
                placeholder="Mid-semester questions"
                error={titleError}
                onChange={(event) => setTitle(event.target.value)}
            />
            {alert !== '' && (
                <p role="alert" className="text-sm text-destructive">
                    {alert}
                </p>
            )}
            {notice !== '' && (
                <p role="status" className="text-sm text-ink-700">
                    {notice}
                </p>
            )}
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-ink-500">
                    The chosen bank keeps its own questions. The new one belongs to this course.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!ready}
                    onClick={copy}
                >
                    {busy ? 'Copying bank…' : 'Copy bank'}
                </Button>
            </div>
        </DrawerSection>
    );
}
