import { Note } from '@/components/ui/feedback/Note';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { ItemSelect } from './ItemSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { ChoiceStatus } from './useCbtChoices';

type Props = {
    /** GET the offerings this lecturer delivers. */
    offerings: string;
    /** The chosen offering's unscheduled examination items, from the item lookup. */
    choices: ReferenceOption[];
    itemStatus: ChoiceStatus;
    item: string;
    errors: Record<string, string>;
    /** The offering is chosen, so the item list is being read. */
    showingItems: boolean;
    blueprintFailed: boolean;
    blueprintLoading: boolean;
    chooseOffering: (option: ReferenceOption | null) => void;
    changeItem: (value: string) => void;
    retryItems: () => void;
};

/**
 * The two choices everything else depends on: the course, then the examination item of that course that
 * has no sitting yet. The banks, the paper and the window are built on the item chosen here.
 */
export function SittingSubject({
    offerings,
    choices,
    itemStatus,
    item,
    errors,
    showingItems,
    blueprintFailed,
    blueprintLoading,
    chooseOffering,
    changeItem,
    retryItems,
}: Props) {
    return (
        <>
            <SearchableSelect
                href={offerings}
                name="offering"
                label="Course offering"
                hint="Search by course code or title. The item and the banks below come from the course you choose."
                required
                error={errors.offering}
                onSelect={chooseOffering}
            />
            {!showingItems && (
                <Note amber>
                    Choose the course offering first. Only its unscheduled examination items appear, and only its
                    question banks can be chosen from.
                </Note>
            )}
            {showingItems && (
                <ItemSelect
                    choices={choices}
                    status={itemStatus}
                    value={item}
                    error={errors.item}
                    change={changeItem}
                    retry={retryItems}
                />
            )}
            {blueprintFailed && (
                <p role="alert" className="text-sm text-ink-700">
                    The blueprint of that item could not be loaded. Choose the item again to retry.
                </p>
            )}
            {!blueprintFailed && blueprintLoading && (
                <p role="status" className="text-sm text-ink-500">
                    Loading the item's banks and marks…
                </p>
            )}
        </>
    );
}
