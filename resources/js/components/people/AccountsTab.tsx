import { Form, Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/data-display/Badge';
import { Button } from '@/components/ui/button';
import { Input } from '@/components/ui/input';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { RegistryPagination } from '@/components/academics/RegistryPagination';
import { AccountCard } from './AccountCard';
import { AccountRow } from './AccountRow';
import { ProvisionAccount } from './ProvisionAccount';
import type { AccountSummary, PeoplePermissions } from './types';

type Props = {
    accounts: AccountSummary[];
    q: string;
    previous: string | null;
    next: string | null;
    self: string;
    permissions: PeoplePermissions;
    directoryHref: string;
    provisionHref: string;
};

function EmptyAccounts({ q, directoryHref }: { q: string; directoryHref: string }) {
    if (q === '') {
        return <p>No accounts are available.</p>;
    }

    return (
        <p>
            No accounts match “{q}”.{' '}
            <Link className="text-primary underline underline-offset-4" href={directoryHref}>
                Clear search
            </Link>
        </p>
    );
}

export function AccountsTab({
    accounts,
    q,
    previous,
    next,
    self,
    permissions,
    directoryHref,
    provisionHref,
}: Props) {
    const columns = permissions.inspect_roles
        ? ['Person', 'Role', 'Unit', 'MFA', 'Last active', 'Status', 'Actions']
        : ['Person', 'Unit', 'MFA', 'Last active', 'Status', 'Actions'];

    return (
        <RegistryPanel
            title="Staff and administrators"
            subtitle="Roles that carry oversight, academic or technical authority"
            headingId="people-accounts"
            actions={<Badge tone="slate">{accounts.length} shown</Badge>}
        >
            {permissions.provision && <ProvisionAccount action={provisionHref} />}
            <Form
                action={directoryHref}
                method="get"
                className="flex flex-wrap items-end gap-3 border-b border-ink-100 pb-4"
            >
                {({ processing }) => (
                    <>
                        <label className="grid min-w-0 flex-1 gap-2 text-sm font-medium">
                            Find by name or email
                            <Input name="q" defaultValue={q} />
                        </label>
                        <Button className="min-h-11" disabled={processing}>Search</Button>
                        {processing && <p role="status">Searching…</p>}
                    </>
                )}
            </Form>
            {!accounts.length && <EmptyAccounts q={q} directoryHref={directoryHref} />}
            {accounts.length > 0 && (
                <>
                    <div className="hidden sm:block">
                        <RegistryTable title="Matching accounts" columns={columns}>
                            {accounts.map((account) => (
                                <AccountRow
                                    key={account.id}
                                    account={account}
                                    permissions={permissions}
                                    self={account.id === self}
                                />
                            ))}
                        </RegistryTable>
                    </div>
                    <ul className="space-y-3 sm:hidden">
                        {accounts.map((account) => (
                            <AccountCard
                                key={account.id}
                                account={account}
                                permissions={permissions}
                                self={account.id === self}
                            />
                        ))}
                    </ul>
                </>
            )}
            <RegistryPagination
                label="Account pages"
                item="page"
                previous={previous}
                next={next}
                headingId="people-accounts"
            />
        </RegistryPanel>
    );
}