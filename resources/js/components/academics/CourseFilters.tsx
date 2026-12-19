import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { categoryLabel, type CatalogueFilterOptions, type CatalogueFilters } from './academicCoreTypes';

/**
 * The catalogue search row. Placement facets are applied on the server because the
 * catalogue is paged, so applying a filter always restarts at page one.
 */
export function CourseFilters({ filters, options, action, clearHref }: {
    filters: CatalogueFilters;
    options: CatalogueFilterOptions;
    action: string;
    clearHref: string;
}) {
    const [open, setOpen] = useState(false);
    const active = [filters.level, filters.semester, filters.requirement]
        .filter((value) => value !== null)
        .length;

    return (
        <Form
            action={action}
            method="get"
            // A remounting GET visit throws away a term typed while it is still on the wire.
            options={{ preserveState: true }}
            className="border-b border-ink-100 pb-4"
        >
            {({ processing }) => (
                <Collapsible open={open} onOpenChange={setOpen}>
                    <input type="hidden" name="section" value="catalogue" />
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-0 flex-1 basis-56">
                                <span className="sr-only">Search courses</span>
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                                />
                                <Input
                                    name="q"
                                    defaultValue={filters.q ?? ''}
                                    placeholder="Search by course code or title"
                                    aria-label="Search courses"
                                    className="pl-9"
                                />
                            </label>
                            <CollapsibleTrigger asChild>
                                <Button
                                    type="button"
                                    variant={active ? 'default' : 'outline'}
                                    size="sm"
                                    aria-label="Filters"
                                >
                                    <Icon name="filter" />
                                    Filters
                                    {active > 0 && (
                                        <span className="rounded-full bg-white/25 px-1.5 py-0.5 text-[11px] leading-none">
                                            {active}
                                        </span>
                                    )}
                                </Button>
                            </CollapsibleTrigger>
                        </div>
                        <CollapsibleContent>
                            <div className="flex flex-wrap items-end gap-3 rounded-md border border-ink-100 p-3">
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Level
                                    <NativeSelect name="level" defaultValue={filters.level ?? ''}>
                                        <NativeSelectOption value="">Any level</NativeSelectOption>
                                        {options.levels.map((level) => (
                                            <NativeSelectOption key={level} value={level}>
                                                {level}
                                            </NativeSelectOption>
                                        ))}
                                    </NativeSelect>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Semester
                                    <NativeSelect
                                        name="semester"
                                        defaultValue={filters.semester === null ? '' : String(filters.semester)}
                                    >
                                        <NativeSelectOption value="">Any semester</NativeSelectOption>
                                        {options.semesters.map((semester) => (
                                            <NativeSelectOption key={semester} value={semester}>
                                                {`Semester ${semester}`}
                                            </NativeSelectOption>
                                        ))}
                                    </NativeSelect>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Requirement
                                    <NativeSelect name="requirement" defaultValue={filters.requirement ?? ''}>
                                        <NativeSelectOption value="">Any requirement</NativeSelectOption>
                                        {options.requirements.map((requirement) => (
                                            <NativeSelectOption key={requirement} value={requirement}>
                                                {categoryLabel[requirement]}
                                            </NativeSelectOption>
                                        ))}
                                    </NativeSelect>
                                </label>
                                <Button disabled={processing} size="sm">
                                    Apply filters
                                </Button>
                                <Link className="inline-flex min-h-9 items-center underline" href={clearHref}>
                                    Clear
                                </Link>
                                {processing && <p role="status">Searching…</p>}
                            </div>
                        </CollapsibleContent>
                    </div>
                </Collapsible>
            )}
        </Form>
    );
}
