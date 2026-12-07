import { ValidatedInput, ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { RubricLevelFields } from './RubricLevelFields';

export type RubricLevel = {
    clientKey?: string;
    label: string;
    points: string;
    description: string;
};
export type RubricCriterion = {
    clientKey?: string;
    title: string;
    description: string;
    levels: RubricLevel[];
};
export type RubricCriteria = RubricCriterion[];

/** Ceiling the server applies to one rubric: see the rules that normalise an assignment rubric. */
const MAX_CRITERIA = 50;
const MAX_LEVELS = 20;
const MIN_LEVELS = 2;

interface Props {
    criteria: RubricCriteria;
    maximum: string;
    onChange: (criteria: RubricCriteria) => void;
}

/**
 * The criteria a marker scores an assignment against. Rows are added and removed, so the names follow
 * the submitted order — `criteria[i][title]` and `criteria[i][levels][j][...]` — while React follows the
 * row's own client key. Criterion maxima must add up to the item maximum, and every criterion carries
 * between two and twenty levels.
 */
export function RubricEditor({ criteria, maximum, onChange }: Props) {
    const updateCriterion = (criterionIndex: number, patch: Partial<RubricCriterion>) => {
        onChange(
            criteria.map((criterion, i) => (i === criterionIndex ? { ...criterion, ...patch } : criterion)),
        );
    };

    const updateLevel = (criterionIndex: number, levelIndex: number, patch: Partial<RubricLevel>) => {
        const criterion = criteria[criterionIndex];
        updateCriterion(criterionIndex, {
            levels: criterion.levels.map((level, i) => (i === levelIndex ? { ...level, ...patch } : level)),
        });
    };

    const addCriterion = () =>
        onChange([
            ...criteria,
            {
                clientKey: crypto.randomUUID(),
                title: '',
                description: '',
                levels: [
                    { clientKey: crypto.randomUUID(), label: '', points: '0', description: '' },
                    { clientKey: crypto.randomUUID(), label: '', points: '', description: '' },
                ],
            },
        ]);

    return (
        <fieldset className="grid min-w-0 gap-4 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">Scored marking rubric</legend>
            <p>
                Criterion maxima must add up to the assessment maximum. Leave the rubric empty to enter a
                total mark directly.
            </p>
            {criteria.map((criterion, criterionIndex) => (
                <fieldset
                    className="grid min-w-0 gap-4 rounded-lg border p-4"
                    key={criterion.clientKey ?? criterionIndex}
                >
                    <legend className="px-1 text-base font-semibold">Criterion {criterionIndex + 1}</legend>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Criterion title
                        <ValidatedInput
                            required
                            name={`criteria[${criterionIndex}][title]`}
                            value={criterion.title}
                            onChange={(event) =>
                                updateCriterion(criterionIndex, { title: event.target.value })
                            }
                        />
                    </Label>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Criterion guidance
                        <ValidatedTextarea
                            name={`criteria[${criterionIndex}][description]`}
                            value={criterion.description}
                            onChange={(event) =>
                                updateCriterion(criterionIndex, { description: event.target.value })
                            }
                        />
                    </Label>
                    {criterion.levels.map((level, levelIndex) => (
                        <RubricLevelFields
                            key={level.clientKey ?? levelIndex}
                            levelIndex={levelIndex}
                            level={level}
                            maximum={maximum}
                            prefix={`criteria[${criterionIndex}][levels][${levelIndex}]`}
                            change={(patch) => updateLevel(criterionIndex, levelIndex, patch)}
                            remove={
                                criterion.levels.length > MIN_LEVELS
                                    ? () =>
                                          updateCriterion(criterionIndex, {
                                              levels: criterion.levels.filter((_, i) => i !== levelIndex),
                                          })
                                    : undefined
                            }
                        />
                    ))}
                    <Button
                        variant="outline"
                        type="button"
                        disabled={criterion.levels.length >= MAX_LEVELS}
                        onClick={() =>
                            updateCriterion(criterionIndex, {
                                levels: [
                                    ...criterion.levels,
                                    { clientKey: crypto.randomUUID(), label: '', points: '', description: '' },
                                ],
                            })
                        }
                    >
                        Add level to criterion {criterionIndex + 1}
                    </Button>
                    <Button
                        variant="outline"
                        type="button"
                        onClick={() => onChange(criteria.filter((_, i) => i !== criterionIndex))}
                    >
                        Remove criterion {criterionIndex + 1}
                    </Button>
                </fieldset>
            ))}
            <Button
                variant="outline"
                type="button"
                disabled={criteria.length >= MAX_CRITERIA}
                onClick={addCriterion}
            >
                Add criterion
            </Button>
        </fieldset>
    );
}
