import { Form, Link } from '@inertiajs/react';
import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { roleLabel, statusLabel } from './labels';
import type { AccountStatus, RoleRegisterRow } from './types';

const statuses: AccountStatus[] = ['active', 'suspended', 'disabled'];

/** The register's search row: term, filter facets and the export of the current results. */
export function AccountFilters({ q, filters, directoryHref, exportHref, roleRegister }: {
    q: string;
    filters: { status: string | null; role: string | null };
    directoryHref: string;
    exportHref: string;
    roleRegister: RoleRegisterRow[];
}) {
    const [open, setOpen] = useState(false);
    const active = [filters.status, filters.role].filter(Boolean).length;

    return (
        <Form
            action={directoryHref}
            method="get"
            // A GET visit remounts the page by default, and a remount rebuilds the search box from the applied term,
            // so anything typed while the register is still on the wire is thrown away with the node it was typed into.
            options={{ preserveState: true }}
            className="border-b border-ink-100 pb-4"
        >
            {({ processing }) => (
                <Collapsible open={open} onOpenChange={setOpen}>
                    <div className="space-y-3">
                        <div className="flex flex-wrap items-center gap-2">
                            <label className="relative min-w-0 flex-1 basis-56">
                                <span className="sr-only">Search staff</span>
                                <Icon
                                    name="search"
                                    className="pointer-events-none absolute left-2.5 top-1/2 h-4 w-4 -translate-y-1/2 text-ink-400"
                                />
                                <Input
                                    name="q"
                                    defaultValue={q}
                                    placeholder="Search by name, staff ID or unit"
                                    aria-label="Search staff"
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
                            <a className="btn btn-outline btn-sm" download href={exportHref}>
                                <Icon name="download" className="h-4 w-4" />
                                <span>Export</span>
                            </a>
                        </div>
                        <CollapsibleContent>
                            <div className="flex flex-wrap items-end gap-3 rounded-md border border-ink-100 p-3">
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Status
                                    <NativeSelect name="status" defaultValue={filters.status ?? ''}>
                                        <NativeSelectOption value="">Any status</NativeSelectOption>
                                        {statuses.map((value) => (
                                            <NativeSelectOption key={value} value={value}>
                                                {statusLabel(value)}
                                            </NativeSelectOption>
                                        ))}
                                    </NativeSelect>
                                </label>
                                <label className="grid gap-1.5 text-sm font-medium">
                                    Role
                                    <NativeSelect name="role" defaultValue={filters.role ?? ''}>
                                        <NativeSelectOption value="">Any role</NativeSelectOption>
                                        {roleRegister
                                            .filter((row) => row.code !== 'super_admin')
                                            .map((row) => (
                                                <NativeSelectOption key={row.code} value={row.code}>
                                                    {roleLabel(row.code)}
                                                </NativeSelectOption>
                                            ))}
                                    </NativeSelect>
                                </label>
                                <Button disabled={processing} size="sm">
                                    Apply filters
                                </Button>
                                <Link
                                    className="inline-flex min-h-9 items-center underline"
                                    href={directoryHref}
                                >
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
