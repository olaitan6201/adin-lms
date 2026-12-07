import { PortalField } from '@/components/forms/PortalForm';
import { ExamWindowControls, type SittingSettings } from '@/components/assessments/exams/ExamWindowControls';
import type { ExamWindowBounds } from '@/components/assessments/exams/localClock';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { CbtBlueprint, CbtPaperQuestion } from '@/types/assessments/cbtDesk';
import { BankSelection } from './BankSelection';
import { PaperBuilder } from './PaperBuilder';
import type { PaperRow } from './usePaperRows';
import type { PaperStatus } from './usePaperQuestions';
import type { ChoiceStatus } from './useCbtChoices';

type Props = {
    /** The item's own fields, plus the marks the paper can reach. */
    blueprint: CbtBlueprint;
    errors: Record<string, string>;
    /** The banks of the course, from the offering-scoped lookup. */
    choices: ReferenceOption[];
    bankStatus: ChoiceStatus;
    retryBanks: () => void;
    onBanks: (chosen: ReferenceOption[]) => void;
    /** The banks the lecturer picked above, which are the only ones this paper is built from. */
    chosen: ReferenceOption[];
    /** The paper being built: its questions, their marks and the running total. */
    paper: PaperProps;
    obtainable: string;
    onObtainable: (value: string) => void;
    bounds: ExamWindowBounds;
    onBounds: (bounds: ExamWindowBounds) => void;
    settings: SittingSettings;
};

/** What the paper section reads, held by the drawer that posts it. */
export type PaperProps = {
    status: PaperStatus;
    /** The questions of the chosen banks, which each bank's dialog is configured out of. */
    palette: CbtPaperQuestion[];
    truncated: boolean;
    rows: PaperRow[];
    assigned: string;
    over: boolean;
    mark: (question: string, points: string) => void;
    toggle: (question: CbtPaperQuestion) => void;
    retry: () => void;
};

/**
 * What a lecturer sets on an examination item: its name, the banks the paper is chosen out of, the
 * questions and marks on it, the total it can reach, then when it runs and which orders are shuffled.
 * The attempt is a single sitting and is not asked.
 */
export function ExaminationFields({
    blueprint,
    errors,
    choices,
    bankStatus,
    retryBanks,
    onBanks,
    chosen,
    paper,
    obtainable,
    onObtainable,
    bounds,
    onBounds,
    settings,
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
            <BankSelection
                choices={choices}
                status={bankStatus}
                blueprint={blueprint.banks ?? []}
                error={errors.banks ?? errors['banks.0']}
                onChange={onBanks}
                retry={retryBanks}
            />
            <PaperBuilder
                status={paper.status}
                banks={chosen}
                blueprint={blueprint.banks ?? []}
                palette={paper.palette}
                truncated={paper.truncated}
                error={errors.paper}
                rows={paper.rows}
                assigned={paper.assigned}
                obtainable={obtainable}
                over={paper.over}
                mark={paper.mark}
                toggle={paper.toggle}
                retry={paper.retry}
            />
            <PortalField
                label="Total marks obtainable"
                name="obtainable"
                type="number"
                min="0.01"
                max="1000"
                step="0.01"
                inputMode="decimal"
                required
                value={obtainable}
                aria-describedby="The marks on the questions add up to this, and it is the total the item is scored out of. A paper may assign less."
                error={errors.obtainable}
                onChange={(event) => onObtainable(event.target.value)}
            />
            <ExamWindowControls
                errors={errors}
                bounds={bounds}
                onBounds={onBounds}
                settings={settings}
            />
        </>
    );
}
