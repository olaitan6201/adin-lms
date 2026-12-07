import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Label } from '@/components/ui/label';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { DrawerSection } from '../admin/DrawerSection';
import { useCbtAction } from './useCbtAction';
import type { CbtCopiedConfig, CbtExam } from '@/types/assessments/cbtDesk';

type Props = {
    /** POST /lecturer/cbt/examinations/copy-config — body `from_exam`, `item`. */
    action: string;
    /** The unscheduled item chosen above, which the copied timing and order are offered for. */
    item: string;
    /** Every sitting this lecturer teaches, so last term's paper is a legal source. */
    exams: CbtExam[];
    /** Hands the answer to the drawer, which writes it into the sitting being drafted. */
    onCopied: (config: CbtCopiedConfig) => void;
};

/** The seconds said the way a person reads them. */
function spoken(seconds: number): string {
    const minutes = Math.max(Math.round(seconds / 60), 1);

    if (minutes % 60 === 0) {
        return `${minutes / 60} ${minutes === 60 ? 'hour' : 'hours'}`;
    }

    if (minutes >= 60) {
        return `${Math.floor(minutes / 60)} h ${minutes % 60} min`;
    }

    return `${minutes} ${minutes === 1 ? 'minute' : 'minutes'}`;
}

function copiedNotice(config: CbtCopiedConfig): string {
    const shuffled = [
        config.shuffle_choices ? 'answer choices' : null,
        config.shuffle_questions ? 'questions' : null,
    ].filter((order): order is string => order !== null);
    const orders = shuffled.length === 0 ? 'nothing shuffled' : `${shuffled.join(' and ')} shuffled`;

    return `Copied a ${spoken(config.window_seconds)} window, ${spoken(config.duration_seconds)} of working time and ${orders}.`;
}

/**
 * Reuses the timing and order a sitting already ran with. The answer is JSON, so the drawer keeps the
 * draft: the copied window length starts at the Opens time already set, and the banks stay chosen here.
 */
export function CopyExaminationSection({ action, item, exams, onCopied }: Props) {
    const [previous, setPrevious] = useState('');
    const [notice, setNotice] = useState('');
    const { busy, error, run } = useCbtAction();
    const ready = previous !== '' && item !== '' && !busy;

    async function copy() {
        setNotice('');
        const config = await run<CbtCopiedConfig>(action, { from_exam: previous, item });

        if (config === null) {
            return;
        }

        onCopied(config);
        setNotice(`${copiedNotice(config)} Check the opening time before you create the sitting.`);
    }

    if (exams.length === 0) {
        return null;
    }

    return (
        <DrawerSection title="Copy settings from a previous examination">
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                Previous examination
                <NativeSelect
                    value={previous}
                    aria-invalid={error !== '' ? true : undefined}
                    onChange={(event) => setPrevious(event.target.value)}
                >
                    <NativeSelectOption value="">Choose an examination</NativeSelectOption>
                    {exams.map((exam) => (
                        <NativeSelectOption key={exam.id} value={exam.id}>
                            {`${exam.title} · ${exam.course} · ${exam.date}`}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </Label>
            {error !== '' && (
                <p role="alert" className="text-sm text-destructive">
                    {error}
                </p>
            )}
            {notice !== '' && (
                <p role="status" className="text-sm text-ink-700">
                    {notice}
                </p>
            )}
            <div className="flex items-center justify-between gap-3">
                <p className="text-sm text-ink-500">
                    Fills this form with that sitting's window, length and order. Its questions and results
                    stay with it.
                </p>
                <Button
                    type="button"
                    variant="outline"
                    disabled={!ready}
                    onClick={copy}
                >
                    {busy ? 'Copying settings…' : 'Copy examination settings'}
                </Button>
            </div>
        </DrawerSection>
    );
}
