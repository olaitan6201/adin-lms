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
    /** What each bank of the course holds, read from the item's blueprint. */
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

/** The palette step of scheduling: which of the course's banks the paper is chosen out of. */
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
                label="Banks to choose questions from"
                hint="Pick the banks whose questions you want in front of you. A bank only supplies the list; the paper below is what the sitting holds."
                name="banks[]"
                choices={choices}
                error={error}
                onChange={onChange}
            />
            {choices.length === 0 && (
                <Note amber>
                    This course has no question bank yet, so there is nothing to choose from. Write questions on
                    the Question banks tab, or copy a bank of the same course from the New bank door.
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
