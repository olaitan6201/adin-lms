import { PortalField } from '@/components/forms/PortalForm';
import { ExamWindowControls } from '@/components/assessments/exams/ExamWindowControls';
import { FixedQuestionSelections } from '@/components/assessments/questions/FixedQuestionSelections';
import { RandomTopicSlots, type DrawRow } from '@/components/assessments/questions/RandomTopicSlots';
import type { CbtBlueprint, CbtDeskData } from '@/types/assessments/cbtDesk';

export function ExaminationFields({
    blueprint,
    defaults,
    points,
    setPoints,
    draws,
    setDraws,
    total,
    errors,
}: {
    blueprint: CbtBlueprint;
    defaults: CbtDeskData['defaults'];
    points: Record<string, string>;
    setPoints: React.Dispatch<React.SetStateAction<Record<string, string>>>;
    draws: DrawRow[];
    setDraws: (values: DrawRow[]) => void;
    total: string | null;
    errors: Record<string, string>;
}) {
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
            <ExamWindowControls
                errors={errors}
                defaults={{
                    opens: defaults.opensAt,
                    closes: defaults.closesAt,
                    durationSeconds: defaults.durationSeconds,
                    maxAttempts: defaults.maxAttempts,
                }}
            />
            <FixedQuestionSelections
                questions={blueprint.questions}
                points={points}
                setPoints={setPoints}
            />
            <RandomTopicSlots topics={blueprint.topics} draws={draws} setDraws={setDraws} />
            <p role="status" aria-atomic="true">
                {total === null
                    ? 'Enter points greater than zero and at most 1000000, with up to 8 decimal places.'
                    : `Selected total: ${total} / ${blueprint.maximum} points`}
            </p>
        </>
    );
}