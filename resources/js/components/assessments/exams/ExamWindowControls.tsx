import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { DurationField } from './DurationField';
import { ExamWindow } from './ExamWindow';
import type { ExamWindowBounds } from './localClock';

/** What a sitting runs for and how the paper is ordered. The attempt itself is not a choice. */
export type SittingSettings = {
    durationSeconds: number;
    shuffleChoices: boolean;
    shuffleQuestions: boolean;
};

const FLAGS = [
    {
        name: 'shuffle_choices',
        setting: 'shuffleChoices',
        label: 'Shuffle the answer choices within each question',
    },
    {
        name: 'shuffle_questions',
        setting: 'shuffleQuestions',
        label: 'Give each candidate the questions in a different order',
    },
] as const;

type Props = {
    errors: Record<string, string>;
    /** The draft's window, owned by the drawer that posts it. */
    bounds: ExamWindowBounds;
    onBounds: (bounds: ExamWindowBounds) => void;
    settings: SittingSettings;
};

/**
 * When a sitting runs and how the paper arrives: the window on the reader's clock, the length in
 * minutes or hours, and the two orders a lecturer may shuffle. A scheduled sitting is attempted once,
 * so the attempt count is not offered as a setting.
 */
export function ExamWindowControls({ errors, bounds, onBounds, settings }: Props) {
    return (
        <>
            <ExamWindow errors={errors} bounds={bounds} onBounds={onBounds} />
            <DurationField
                seconds={settings.durationSeconds}
                error={errors.duration_seconds}
            />
            <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
                <legend className="px-1 text-base font-semibold">Question order</legend>
                {FLAGS.map((flag) => (
                    <Label key={flag.name} className="flex items-start gap-3 leading-normal">
                        <input type="hidden" name={flag.name} value="0" />
                        <Checkbox
                            name={flag.name}
                            value="1"
                            defaultChecked={settings[flag.setting]}
                            className="mt-0.5"
                        />
                        {flag.label}
                    </Label>
                ))}
                <p className="text-sm text-ink-500">
                    A matching question always presents its options in a mixed order. These two settings
                    cover the choices of the other questions and the order the questions arrive in.
                </p>
            </fieldset>
        </>
    );
}
