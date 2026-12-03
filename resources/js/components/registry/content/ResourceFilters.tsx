import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { contentReleaseStates, releaseLabels, type ContentModule } from '@/types/registry/content';

type Props = {
    modules: ContentModule[];
    query: string;
    module: string;
    access: string;
    onQuery: (value: string) => void;
    onModule: (value: string) => void;
    onAccess: (value: string) => void;
    onClear: () => void;
};

/**
 * The resource register's filter row, shaped like the delivery offerings filters: a search field with
 * a Filters toggle holding the facets. The register is already loaded, so every facet narrows it as
 * it changes, and the tab, module and access still land in the page URL.
 */
export function ResourceFilters({ modules, query, module, access, onQuery, onModule, onAccess, onClear }: Props) {
    const applied = [module, access].filter((value) => value !== '').length;
    const [open, setOpen] = useState(applied > 0);

    return (
        <Collapsible open={open} onOpenChange={setOpen} className="mb-4 border-b border-ink-100 pb-4">
            <div className="flex flex-wrap items-center gap-2">
                <label className="relative min-w-0 flex-1 basis-56">
                    <span className="sr-only">Search resources</span>
                    <Icon
                        name="search"
                        className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                    />
                    <Input
                        value={query}
                        onChange={(event) => onQuery(event.currentTarget.value)}
                        placeholder="Search by resource or module title"
                        aria-label="Search resources"
                        className="pl-9"
                    />
                </label>
                <CollapsibleTrigger asChild>
                    <Button
                        type="button"
                        variant={applied ? 'default' : 'outline'}
                        size="sm"
                        aria-label="Filters"
                    >
                        <Icon name="filter" />
                        Filters
                        {applied > 0 && (
                            <span className="rounded-full bg-white/25 px-1.5 py-0.5 text-[11px] leading-none">
                                {applied}
                            </span>
                        )}
                    </Button>
                </CollapsibleTrigger>
            </div>
            <CollapsibleContent>
                <div className="mt-3 flex flex-wrap items-end gap-3 rounded-md border border-ink-100 p-3">
                    <label className="grid gap-1.5 text-sm font-medium">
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
                    <label className="grid gap-1.5 text-sm font-medium">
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
                    {(applied > 0 || query !== '') && (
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
            </CollapsibleContent>
        </Collapsible>
    );
}
