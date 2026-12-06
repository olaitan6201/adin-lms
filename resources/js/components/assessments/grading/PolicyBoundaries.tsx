import { ValidatedInput } from '@/components/assessments/ValidatedFields';
import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';

/** One grade band being drafted: the percent it starts at, its label and its optional grade point. */
export type PolicyBoundary = {
    clientKey?: string;
    minimum: string;
    grade: string;
    points?: string;
};

export const emptyBoundary = (): PolicyBoundary => ({
    clientKey: crypto.randomUUID(),
    minimum: '',
    grade: '',
    points: '',
});

export function PolicyBoundaries({
    boundaries,
    change,
    showPoints = false,
}: {
    boundaries: PolicyBoundary[];
    change: (boundaries: PolicyBoundary[]) => void;
    showPoints?: boolean;
}) {
    function updateBoundary(index: number, patch: Partial<PolicyBoundary>) {
        change(boundaries.map((boundary, i) => (i === index ? { ...boundary, ...patch } : boundary)));
    }

    return (
        <>
            {boundaries.map((boundary, index) => (
                <fieldset
                    className="grid min-w-0 gap-4 rounded-lg border p-4"
                    key={boundary.clientKey ?? index}
                >
                    <legend className="px-1 text-base font-semibold">Boundary {index + 1}</legend>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Minimum percent
                        <ValidatedInput
                            required
                            type="number"
                            min="0"
                            max="100"
                            step="any"
                            name={`boundaries[${index}][minimum]`}
                            value={boundary.minimum}
                            onChange={(event) => updateBoundary(index, { minimum: event.target.value })}
                        />
                    </Label>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Grade label
                        <ValidatedInput
                            required
                            maxLength={30}
                            name={`boundaries[${index}][grade]`}
                            value={boundary.grade}
                            onChange={(event) => updateBoundary(index, { grade: event.target.value })}
                        />
                    </Label>
                    {showPoints && (
                        <Label className="grid min-w-0 gap-2 leading-normal">
                            Grade points
                            <ValidatedInput
                                required
                                type="number"
                                min="0"
                                max="100"
                                step="any"
                                name={`boundaries[${index}][points]`}
                                value={boundary.points ?? ''}
                                onChange={(event) => updateBoundary(index, { points: event.target.value })}
                            />
                        </Label>
                    )}
                    {boundaries.length > 1 && (
                        <Button
                            variant="outline"
                            type="button"
                            onClick={() => change(boundaries.filter((_, i) => i !== index))}
                        >
                            Remove boundary {index + 1}
                        </Button>
                    )}
                </fieldset>
            ))}
            <Button
                variant="outline"
                type="button"
                disabled={boundaries.length >= 40}
                onClick={() => change([...boundaries, emptyBoundary()])}
            >
                Add boundary
            </Button>
        </>
    );
}
