import { Icon } from '@/components/icons/Icon';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { LecturerGradebookStage } from '@/types/lecturer/gradebook';

const STAGES: { value: LecturerGradebookStage; label: string }[] = [
    { value: 'awaiting', label: 'Awaiting result' },
    { value: 'entered', label: 'Entered' },
    { value: 'moderation', label: 'In moderation' },
    { value: 'approved', label: 'Approved' },
    { value: 'published', label: 'Published' },
];

type Props = {
    stage: LecturerGradebookStage | '';
    term: string;
    changeStage: (stage: LecturerGradebookStage | '') => void;
    changeTerm: (term: string) => void;
};

/** The prototype's filter row: the state filter, the student finder and the autosave sentence. */
export function GradebookSheetToolbar({ stage, term, changeStage, changeTerm }: Props) {
    return (
        <div className="mb-4 flex flex-wrap items-center gap-2 px-5 pt-4">
            <span className="inline-flex items-center gap-2">
                <Icon name="filter" className="h-4 w-4 text-ink-500" />
                <NativeSelect
                    size="sm"
                    aria-label="Filter by state"
                    value={stage}
                    onChange={(event) => {
                        changeStage(event.target.value as LecturerGradebookStage | '');
                    }}
                >
                    <NativeSelectOption value="">All states</NativeSelectOption>
                    {STAGES.map((item) => (
                        <NativeSelectOption key={item.value} value={item.value}>
                            {item.label}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </span>
            <span className="inline-flex items-center gap-2">
                <Icon name="search" className="h-4 w-4 text-ink-500" />
                <Input
                    className="h-8 w-44"
                    aria-label="Find student"
                    placeholder="Find student"
                    value={term}
                    onChange={(event) => {
                        changeTerm(event.target.value);
                    }}
                />
            </span>
            <span className="ml-auto text-xs text-ink-400">
                Changes are saved automatically and recorded in the score history
            </span>
        </div>
    );
}
