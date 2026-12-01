import { Icon } from '@/components/icons/Icon';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { statusLabel } from './academicCoreTypes';

export type VersionFilterState = {
    q: string;
    programme: string;
    status: string;
    assignments: string;
};

export const emptyVersionFilters: VersionFilterState = {
    q: '',
    programme: '',
    status: '',
    assignments: '',
};

/** The versions search row. The whole version list is already loaded, so filtering is instant. */
export function VersionFilters({ value, programmes, active, change, clear }: {
    value: VersionFilterState;
    programmes: { code: string; name: string }[];
    active: number;
    change: (patch: Partial<VersionFilterState>) => void;
    clear: () => void;
}) {
    return (
        <div className="flex flex-wrap items-center gap-2 border-b border-ink-100 pb-4">
            <label className="relative min-w-0 flex-1 basis-56">
                <span className="sr-only">Search curriculum versions</span>
                <Icon
                    name="search"
                    className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                />
                <Input
                    value={value.q}
                    placeholder="Search programme, specialisation or code"
                    aria-label="Search curriculum versions"
                    className="pl-9"
                    onChange={(event) => change({ q: event.currentTarget.value })}
                />
            </label>
            <NativeSelect
                aria-label="Filter by programme"
                value={value.programme}
                onChange={(event) => change({ programme: event.currentTarget.value })}
            >
                <NativeSelectOption value="">Any programme</NativeSelectOption>
                {programmes.map((programme) => (
                    <NativeSelectOption key={programme.code} value={programme.code}>
                        {`${programme.name} (${programme.code})`}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
            <NativeSelect
                aria-label="Filter by status"
                value={value.status}
                onChange={(event) => change({ status: event.currentTarget.value })}
            >
                <NativeSelectOption value="">Any status</NativeSelectOption>
                <NativeSelectOption value="draft">{statusLabel.draft}</NativeSelectOption>
                <NativeSelectOption value="reviewed">{statusLabel.reviewed}</NativeSelectOption>
                <NativeSelectOption value="approved">{statusLabel.approved}</NativeSelectOption>
            </NativeSelect>
            <NativeSelect
                aria-label="Filter by course assignments"
                value={value.assignments}
                onChange={(event) => change({ assignments: event.currentTarget.value })}
            >
                <NativeSelectOption value="">With or without courses</NativeSelectOption>
                <NativeSelectOption value="assigned">Courses assigned</NativeSelectOption>
                <NativeSelectOption value="unassigned">No courses assigned</NativeSelectOption>
            </NativeSelect>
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
