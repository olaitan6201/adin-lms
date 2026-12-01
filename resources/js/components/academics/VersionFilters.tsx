import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { statusLabel } from './academicCoreTypes';

export type VersionFilterState = {
    programme: string;
    specialisation: string;
    level: string;
    status: string;
    assignments: string;
};

export const emptyVersionFilters: VersionFilterState = {
    programme: '',
    specialisation: '',
    level: '',
    status: '',
    assignments: '',
};

/**
 * The versions filter bar. Programme and specialisation are institutional references,
 * so they use the server-backed searchable picker instead of a dropdown that overflows.
 * The whole version list is already loaded, so filtering itself is instant.
 */
export function VersionFilters({ value, levels, active, change, clear, resetKey, programmeHref, specialisationHref }: {
    value: VersionFilterState;
    levels: string[];
    active: number;
    change: (patch: Partial<VersionFilterState>) => void;
    clear: () => void;
    resetKey: number;
    programmeHref: string;
    specialisationHref: string;
}) {
    return (
        <div className="flex flex-wrap items-end gap-3 border-b border-ink-100 pb-4">
            <div className="w-full sm:w-56">
                <SearchableSelect
                    key={`programme-${resetKey}`}
                    href={programmeHref}
                    name="programme"
                    label="Programme"
                    onSelect={(option) => change({ programme: option?.value ?? '' })}
                />
            </div>
            <div className="w-full sm:w-56">
                <SearchableSelect
                    key={`specialisation-${resetKey}`}
                    href={specialisationHref}
                    name="specialisation"
                    label="Specialisation"
                    onSelect={(option) => change({ specialisation: option?.value ?? '' })}
                />
            </div>
            <label className="grid gap-1.5 text-sm font-medium">
                Level
                <NativeSelect
                    value={value.level}
                    onChange={(event) => change({ level: event.currentTarget.value })}
                >
                    <NativeSelectOption value="">Any level</NativeSelectOption>
                    {levels.map((level) => (
                        <NativeSelectOption key={level} value={level}>
                            {level}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </label>
            <label className="grid gap-1.5 text-sm font-medium">
                Status
                <NativeSelect
                    value={value.status}
                    onChange={(event) => change({ status: event.currentTarget.value })}
                >
                    <NativeSelectOption value="">Any status</NativeSelectOption>
                    <NativeSelectOption value="draft">{statusLabel.draft}</NativeSelectOption>
                    <NativeSelectOption value="reviewed">{statusLabel.reviewed}</NativeSelectOption>
                    <NativeSelectOption value="approved">{statusLabel.approved}</NativeSelectOption>
                </NativeSelect>
            </label>
            <label className="grid gap-1.5 text-sm font-medium">
                Assigned courses
                <NativeSelect
                    value={value.assignments}
                    onChange={(event) => change({ assignments: event.currentTarget.value })}
                >
                    <NativeSelectOption value="">Any coverage</NativeSelectOption>
                    <NativeSelectOption value="assigned">Courses assigned</NativeSelectOption>
                    <NativeSelectOption value="unassigned">No courses assigned</NativeSelectOption>
                </NativeSelect>
            </label>
            {active > 0 && (
                <Button
                    type="button"
                    variant="outline"
                    size="sm"
                    onClick={clear}
                >
                    Clear filters
                </Button>
            )}
        </div>
    );
}
