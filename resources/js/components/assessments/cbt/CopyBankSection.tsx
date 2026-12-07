import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { PortalField } from '@/components/forms/PortalForm';
import { DrawerSection } from '../admin/DrawerSection';
import { useCbtAction } from './useCbtAction';
import { useCbtChoices } from './useCbtChoices';
import type { CbtBlueprintBank, CbtCopiedBank } from '@/types/assessments/cbtDesk';

type Props = {
    /** POST /lecturer/cbt/banks/copy — body `from_bank`, `course`, `title`; answers `{ bank }`. */
    action: string;
    /** GET /lecturer/cbt/banks, read with ?course= so only this course's banks are offered. */
    banks: string;
    /** The chosen course's uuid; the source and the new bank both belong to it. */
    course: string;
    /** Hands the new bank back so the drawer can file its first question in it. */
    onCopied: (bank: CbtBlueprintBank) => void;
};

function bankLabel(label: string, description: string | null): string {
    return description === null || description === '' ? label : `${label} · ${description}`;
}

/**
 * Carries the questions of a bank of this same course into a new bank, so a topic that starts a term
 * without questions does not have to be written out again. Only a bank of the chosen course is offered:
 * the questions have to belong to what the lecturer is teaching. The action answers with JSON, so the
 * bank being drafted stays on the page while the copy is made.
 */
export function CopyBankSection({ action, banks, course, onCopied }: Props) {
    const [source, setSource] = useState('');
    const [title, setTitle] = useState('');
    const [notice, setNotice] = useState('');
    const lookup = useCbtChoices(`${banks}?course=${course}`);
    const { busy, error, fields, run } = useCbtAction();
    const titleError = fields.title;
    const alert = error !== '' && error !== titleError ? error : '';
    const ready = source !== '' && title.trim() !== '' && course !== '' && !busy;

    async function copy() {
        setNotice('');
        const reply = await run<CbtCopiedBank>(action, {
            from_bank: source,
            course,
            title: title.trim(),
        });

        if (reply === null) {
            return;
        }

        if (reply.bank !== null) {
            setNotice(`“${reply.bank.title}” now belongs to this course.`);
            onCopied(reply.bank);
            setTitle('');
            setSource('');

            return;
        }

        setNotice(`“${title.trim()}” now belongs to this course.`);
        setTitle('');
        setSource('');
    }

    if (lookup.status === 'loading') {
        return (
            <DrawerSection title="Copy questions from a bank of this course">
                <p role="status" className="text-sm text-ink-500">
                    Loading this course's banks…
                </p>
            </DrawerSection>
        );
    }

    if (lookup.status === 'failed') {
        return (
            <DrawerSection title="Copy questions from a bank of this course">
                <p role="alert" className="text-sm text-ink-700">
                    This course's banks could not be loaded, so nothing can be copied yet.
                </p>
                <Button type="button" variant="outline" onClick={lookup.reload}>
                    Try again
                </Button>
            </DrawerSection>
        );
    }

    return (
        <DrawerSection title="Copy questions from a bank of this course">
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                Bank to copy
                <NativeSelect
                    value={source}
                    aria-invalid={alert !== '' ? true : undefined}
                    onChange={(event) => setSource(event.target.value)}
                >
                    <NativeSelectOption value="">Choose a bank</NativeSelectOption>
                    {lookup.options.map((bank) => (
                        <NativeSelectOption key={bank.value} value={bank.value}>
                            {bankLabel(bank.label, bank.description)}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </Label>
            {lookup.options.length === 0 && (
                <p role="status" className="text-sm text-ink-500">
                    This course has no bank to copy yet. Write the first one below.
                </p>
            )}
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
