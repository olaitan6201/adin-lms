import { Button } from '@/components/ui/button';
import { Note } from '@/components/ui/feedback/Note';
import { SearchableMultiSelect } from '@/components/forms/SearchableMultiSelect';
import { questionKindLabels } from '@/types/assessments/cbtDesk';
import { DrawerSection } from '../admin/DrawerSection';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { CbtBlueprintBank } from '@/types/assessments/cbtDesk';
import type { ChoiceStatus } from './useCbtChoices';

type Props = {
    /** The banks this course holds, read from the offering-scoped lookup. */
    choices: ReferenceOption[];
    status: ChoiceStatus;
    /** What the chosen item's blueprint says each bank can draw. */
    blueprint: CbtBlueprintBank[];
    error?: string;
    onChange: (chosen: ReferenceOption[]) => void;
    retry: () => void;
};

function kindNames(types: string): string {
    return types
        .split(',')
        .map((type) => type.trim())
        .filter(Boolean)
        .map((type) => questionKindLabels[type] ?? type)
        .join(' · ');
}

/** The bank step of scheduling: which of the course's banks a sitting may draw from. */
export function BankSelection({ choices, status, blueprint, error, onChange, retry }: Props) {
    if (status === 'loading') {
        return (
            <DrawerSection title="Question banks">
                <p role="status" className="text-sm text-ink-500">
                    Loading this course's banks…
                </p>
            </DrawerSection>
        );
    }

    if (status === 'failed') {
        return (
            <DrawerSection title="Question banks">
                <p role="alert" className="text-sm text-ink-700">
                    This course's banks could not be loaded, so no bank can be chosen yet.
                </p>
                <Button type="button" variant="outline" onClick={retry}>
                    Try again
                </Button>
            </DrawerSection>
        );
    }

    return (
        <DrawerSection title="Question banks">
            <SearchableMultiSelect
                label="Banks this sitting draws from"
                hint="Choose every bank of this course that may contribute questions. A paper is drawn across the banks you pick."
                name="banks[]"
                choices={choices}
                error={error}
                onChange={onChange}
            />
            {choices.length === 0 && (
                <Note amber>
                    This course has no question bank yet, so nothing can be drawn. Copy a bank from an earlier
                    one below, or write questions on the Question banks tab first.
                </Note>
            )}
            {blueprint.length === 0 ? (
                <p role="status" className="text-sm text-ink-500">
                    No bank of this course holds questions yet.
                </p>
            ) : (
                <ul className="grid gap-1 text-sm text-ink-600">
                    {blueprint.map((bank) => (
                        <li key={bank.id}>
                            {bank.title} · {bank.items} {bank.items === 1 ? 'question' : 'questions'}
                            {bank.types === '' ? '' : ` · ${kindNames(bank.types)}`}
                        </li>
                    ))}
                </ul>
            )}
        </DrawerSection>
    );
}
