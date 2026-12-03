import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { contentReleaseStates, releaseLabels, type ContentModule } from '@/types/registry/content';

type Props = {
    modules: ContentModule[];
    module: string;
    access: string;
    onModule: (value: string) => void;
    onAccess: (value: string) => void;
    onClear: () => void;
};

/** Narrows the resource register already in the desk page; every facet also lands in the page URL. */
export function ResourceFilters({ modules, module, access, onModule, onAccess, onClear }: Props) {
    const active = module !== '' || access !== '';

    return (
        <div className="mb-4 flex flex-wrap items-end gap-3 rounded-md border border-ink-100 p-3">
            <label className="grid gap-1.5 text-[13px] font-medium text-ink-700">
                Module
                <NativeSelect
                    aria-label="Filter resources by module"
                    value={module}
                    onChange={(event) => onModule(event.currentTarget.value)}
                >
                    <NativeSelectOption value="">All modules</NativeSelectOption>
                    {modules.map((row) => (
                        <NativeSelectOption
                            key={row.id}
                            value={row.id}
                        >
                            {`Week ${row.order} · ${row.title}`}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </label>
            <label className="grid gap-1.5 text-[13px] font-medium text-ink-700">
                Access
                <NativeSelect
                    aria-label="Filter resources by access"
                    value={access}
                    onChange={(event) => onAccess(event.currentTarget.value)}
                >
                    <NativeSelectOption value="">Any access</NativeSelectOption>
                    {contentReleaseStates.map((state) => (
                        <NativeSelectOption
                            key={state}
                            value={state}
                        >
                            {releaseLabels[state]}
                        </NativeSelectOption>
                    ))}
                </NativeSelect>
            </label>
            {active && (
                <Button
                    type="button"
                    size="sm"
                    variant="outline"
                    onClick={onClear}
                >
                    Clear filters
                </Button>
            )}
        </div>
    );
}
