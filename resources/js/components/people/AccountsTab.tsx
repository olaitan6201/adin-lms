import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { focusAfterRegistryNavigation } from '@/components/academics/registryFocus';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { Pagination, PaginationContent, PaginationItem, PaginationNext, PaginationPrevious } from '@/components/ui/pagination';
import { AccountDetailsDrawer } from './AccountDetailsDrawer';
import { AccountFilters } from './AccountFilters';
import { AccountRow } from './AccountRow';
import { ProvisionForm } from './ProvisionAccount';
import type { AccessDetails, AccountSummary, PeoplePermissions, RoleRegisterRow } from './types';

type Props = {
    accounts: AccountSummary[];
    q: string;
    filters: { status: string | null; role: string | null };
    previous: string | null;
    next: string | null;
    self: string;
    permissions: PeoplePermissions;
    directoryHref: string;
    provisionHref: string;
    exportHref: string;
    roleRegister: RoleRegisterRow[];
    access: AccessDetails | null;
};

/** Points the desk URL at one account's drawer payload, or at the plain list when null. */
function withAccount(url: string, accountId: string | null): string {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);
    if (accountId === null) {
        params.delete('account');
    } else {
        params.set('account', accountId);
    }
    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}

function EmptyAccounts({ q, directoryHref, filtered }: {
    q: string;
    directoryHref: string;
    filtered: boolean;
}) {
    if (q === '' && !filtered) {
        return <p>No accounts are available.</p>;
    }

    return (
        <p>
            No accounts match the current search.{' '}
            <Link className="text-primary underline underline-offset-4" href={directoryHref}>
                {q === '' ? 'Clear filters' : 'Clear search'}
            </Link>
        </p>
    );
}

export function AccountsTab({
    accounts,
    q,
    filters,
    previous,
    next,
    self,
    permissions,
    directoryHref,
    provisionHref,
    exportHref,
    roleRegister,
    access,
}: Props) {
    const { url } = usePage<{ url: string }>();
    const [inviting, setInviting] = useState(false);
    const [pending, setPending] = useState(false);
    const openAccount = new URLSearchParams(url.split('?')[1] ?? '').get('account');
    const selected = accounts.find((account) => account.id === openAccount) ?? null;
    const columns = permissions.inspect_roles
        ? ['Person', 'Role', 'Unit', 'MFA', 'Last active', 'Status', { label: 'Actions', width: '100px' }]
        : ['Person', 'Unit', 'MFA', 'Last active', 'Status', { label: 'Actions', width: '100px' }];
    const filtered = filters.status !== null || filters.role !== null;
    const hasPages = previous !== null || next !== null;
    const start = () => setPending(true);
    const finish = () => setPending(false);

    function focusHeading() {
        focusAfterRegistryNavigation('people-accounts');
    }

    function closeInvite() {
        setInviting(false);
    }

    function closeDetails() {
        router.visit(withAccount(url, null), { only: ['access'], preserveScroll: true });
    }

    return (
        <RegistryPanel
            title="Staff and administrators"
            subtitle="Roles that carry oversight, academic or technical authority"
            headingId="people-accounts"
            actions={
                <div className="flex items-center gap-2">
                    <Badge tone="slate">{accounts.length} shown</Badge>
                    {permissions.provision && (
                        <Action
                            icon="userPlus"
                            variant="primary"
                            size="sm"
                            onClick={() => setInviting(true)}
                        >
                            Invite user
                        </Action>
                    )}
                </div>
            }
        >
            <AccountFilters
                q={q}
                filters={filters}
                directoryHref={directoryHref}
                exportHref={exportHref}
                roleRegister={roleRegister}
            />
            {!accounts.length && (
                <EmptyAccounts q={q} directoryHref={directoryHref} filtered={filtered} />
            )}
            {accounts.length > 0 && (
                <RegistryTable title="Matching accounts" columns={columns}>
                    {accounts.map((account) => (
                        <AccountRow
                            key={account.id}
                            account={account}
                            showRole={permissions.inspect_roles}
                            detailsHref={withAccount(url, account.id)}
                        />
                    ))}
                </RegistryTable>
            )}
            {hasPages && (
                <Pagination>
                    <PaginationContent>
                        {previous && (
                            <PaginationItem>
                                <PaginationPrevious
                                    href={previous}
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {next && (
                            <PaginationItem>
                                <PaginationNext
                                    href={next}
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {pending && <li role="status">Loading page…</li>}
                    </PaginationContent>
                </Pagination>
            )}
            {selected && (
                <AccountDetailsDrawer
                    account={selected}
                    permissions={permissions}
                    self={selected.id === self}
                    details={access?.account.id === selected.id ? access : null}
                    close={closeDetails}
                />
            )}
            {inviting && (
                <Drawer
                    title="Invite user"
                    subtitle="Creates the account and sends its password link."
                    close={closeInvite}
                >
                    <ProvisionForm action={provisionHref} onProvisioned={closeInvite} />
                </Drawer>
            )}
        </RegistryPanel>
    );
}
