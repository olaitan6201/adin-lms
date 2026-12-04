import type { ItemKind } from '@/components/assessments/contracts';
import type { PolicyDefinition } from '@/components/assessments/grading/SetupBook';
import type { GradebookPolicy } from '@/types/assessments/gradebookDesk';

export function editorPolicy(policy: GradebookPolicy): PolicyDefinition {
    const configuration = policy.configuration;

    return {
        rounding: configuration.rounding,
        boundaries: configuration.boundaries.map((boundary) => ({
            minimum: boundary.minimum,
            grade: boundary.grade,
        })),
        items: configuration.items.map((item) => ({
            id: item.id,
            title: item.title,
            kind: item.kind as ItemKind,
            weight: item.weight,
            maximum: item.maximum,
            rubric: item.rubric,
            criteria: item.criteria.map((criterion) => ({
                title: criterion.title,
                description: criterion.description,
                levels: criterion.levels.map((level) => ({
                    label: level.label,
                    points: level.points,
                    description: level.description,
                })),
            })),
        })),
    };
}
