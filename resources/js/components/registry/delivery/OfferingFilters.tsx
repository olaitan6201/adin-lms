import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import type { IntakeChoices } from './intakeTypes';
import { activeFacets, modeLabels, type DeliveryRegisterFilters, type DeliveryState } from '@/types/registry/delivery';

type Props = {
    filters: DeliveryRegisterFilters;
    choices: IntakeChoices;
    /** The pipeline card the register is narrowed to, kept while other facets change. */
    state: DeliveryState | null;
    /** The offering whose roster is open, kept so filtering cannot close it. */
    offering: string | null;
    action: string;
    /** The scoped lecturer lookup, null for a desk that does not serve it, which leaves the facet out. */
    lecturers: string | null;
    clearHref: string;
};

/**
 * The offering register's filter row. The register is paged, so every facet is applied on the server
 * and applying one restarts at page one. The terms, sections and modes come from the institutional
 * choice lists served with the desk and the lead instructor from the scoped lecturer lookup, so an
 * operator never types a reference. A desk that does not serve that lookup passes null, and the lead
 * facet is left out rather than rendered against an endpoint that would refuse it.
 */
export function OfferingFilters({ filters, choices, state, offering, action, lecturers, clearHref }: Props) {
    const applied = activeFacets(filters);
    const [open, setOpen] = useState(applied > 0);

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
                    <input type="hidden" name="state" value={state ?? ''} />
                    <input type="hidden" name="offering" value={offering ?? ''} />
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-0 flex-1 basis-56">
                                <span className="sr-only">Search offerings</span>
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                                />
                                <Input
                                    name="q"
                                    defaultValue={filters.q ?? ''}
                                    placeholder="Search by reference, course code or title"
                                    aria-label="Search offerings"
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
                            <div className="flex flex-wrap items-end gap-3 rounded-md border border-ink-100 p-3">
                                <TermFacet choices={choices} value={filters.term} />
                                <SectionFacet choices={choices} value={filters.section} />
                                <ModeFacet choices={choices} value={filters.mode} />
                                {lecturers !== null && (
                                    <div className="min-w-0 flex-1 basis-56">
                                        <SearchableSelect
                                            href={lecturers}
                                            name="lead"
                                            label="Lead instructor"
                                            hint="Only lecturers on the staff register are offered."
                                            initialValue={filters.lead ?? ''}
                                            initialLabel={filters.leadLabel ?? ''}
                                        />
                                    </div>
                                )}
                                <Button size="sm" disabled={processing}>Apply filters</Button>
                                <Link className="inline-flex min-h-9 items-center underline" href={clearHref}>
                                    Clear
                                </Link>
                                {processing && <p role="status">Filtering offerings…</p>}
                            </div>
                        </CollapsibleContent>
                    </div>
                </Collapsible>
            )}
        </Form>
    );
}

function TermFacet({ choices, value }: { choices: IntakeChoices; value: string | null }) {
    return (
        <label className="grid gap-1.5 text-sm font-medium">
            Term
            <NativeSelect name="term" defaultValue={value ?? ''}>
                <NativeSelectOption value="">Any term</NativeSelectOption>
                {choices.terms.map((term) => (
                    <NativeSelectOption key={term.value} value={term.value}>
                        {term.label}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </label>
    );
}

function SectionFacet({ choices, value }: { choices: IntakeChoices; value: string | null }) {
    return (
        <label className="grid gap-1.5 text-sm font-medium">
            Section
            <NativeSelect name="section" defaultValue={value ?? ''}>
                <NativeSelectOption value="">Any section</NativeSelectOption>
                {choices.sections.map((section) => (
                    <NativeSelectOption key={section} value={section}>
                        {`Section ${section}`}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </label>
    );
}

function ModeFacet({ choices, value }: { choices: IntakeChoices; value: string | null }) {
    return (
        <label className="grid gap-1.5 text-sm font-medium">
            Mode
            <NativeSelect name="mode" defaultValue={value ?? ''}>
                <NativeSelectOption value="">Any mode</NativeSelectOption>
                {choices.modes.map((mode) => (
                    <NativeSelectOption key={mode} value={mode}>
                        {modeLabels[mode] ?? mode}
                    </NativeSelectOption>
                ))}
            </NativeSelect>
        </label>
    );
}
