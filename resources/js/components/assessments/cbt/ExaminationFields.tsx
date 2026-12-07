import { PortalField } from '@/components/forms/PortalForm';
import { ExamWindowControls, type SittingSettings } from '@/components/assessments/exams/ExamWindowControls';
import type { ExamWindowBounds } from '@/components/assessments/exams/localClock';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { CbtBlueprint } from '@/types/assessments/cbtDesk';
import { BankSelection } from './BankSelection';
import type { ChoiceStatus } from './useCbtChoices';

type Props = {
    blueprint: CbtBlueprint;
    errors: Record<string, string>;
    /** The banks of the chosen course, from the offering-scoped lookup. */
    choices: ReferenceOption[];
    status: ChoiceStatus;
    retry: () => void;
    onBanks: (chosen: ReferenceOption[]) => void;
    bounds: ExamWindowBounds;
    onBounds: (bounds: ExamWindowBounds) => void;
    settings: SittingSettings;
    /** A copied sitting's timing and order, so the seeded fields restart on those values. */
    revision: number;
};

/**
 * What a lecturer sets on an examination item: its name, the banks it draws from, when it runs, how
 * long a candidate has and which orders are shuffled. The attempt is a single sitting and is not asked.
 */
export function ExaminationFields({
    blueprint,
    errors,
    choices,
    status,
    retry,
    onBanks,
    bounds,
    onBounds,
    settings,
    revision,
}: Props) {
    return (
        <>
            <PortalField
                label="Examination title"
                name="title"
                required
                maxLength={191}
                defaultValue={blueprint.title}
                error={errors.title}
            />
            <p role="status" className="text-sm text-ink-500">
                The item is worth {blueprint.maximum} marks. The drawn paper has to reach that total.
            </p>
            <BankSelection
                choices={choices}
                status={status}
                blueprint={blueprint.banks ?? []}
                error={errors.banks ?? errors['banks.0']}
                onChange={onBanks}
                retry={retry}
            />
            <ExamWindowControls
                key={revision}
                errors={errors}
                bounds={bounds}
                onBounds={onBounds}
                settings={settings}
            />
        </>
    );
}
