import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { GrantAccess } from './GrantAccess';
import { MfaStanding, StatusBadge } from './AccountRow';
import { AccountStatusControl } from './AccountStatusControl';
import { permissionLabel, roleLabel, scopeLabel } from './labels';
import { PersonAvatar } from './PersonAvatar';
import type { AccessDetails, AccountSummary, PeoplePermissions } from './types';

function IdentityLine({ label, children }: {
    label: string;
    children: React.ReactNode;
}) {
    return (
        <div className="flex gap-2">
            <dt className="w-28 shrink-0 text-ink-500">{label}</dt>
            <dd className="min-w-0 flex-1 wrap-anywhere">{children}</dd>
        </div>
    );
}

/** The single details drawer for one account: identity, status, and its grant ledger. */
export function AccountDetailsDrawer({ account, permissions, self, details, close }: {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
    details: AccessDetails | null;
    close: () => void;
}) {
    const role = account.roles?.[0];
    const subtitle = role
        ? `${roleLabel(role.code)} · ${account.unit ?? scopeLabel(role.scope)}`
        : account.email;

    return (
        <Drawer
            title={account.full_name}
            subtitle={subtitle}
            close={close}
            wrapTabFocus
        >
            <div className="flex items-center gap-3">
                <PersonAvatar account={account} large />
                <div className="flex flex-wrap gap-1.5">
                    <MfaStanding enrolled={account.mfa} />
                    <StatusBadge status={account.status} />
                </div>
            </div>
            <dl className="space-y-2 text-sm">
                <IdentityLine label="Identifier">{account.identifier}</IdentityLine>
                <IdentityLine label="Email">{account.email}</IdentityLine>
                <IdentityLine label="Last active">
                    {account.last_active === '' ? 'Never signed in' : account.last_active}
                </IdentityLine>
            </dl>
            {account.privileged && (
                <p className="rounded-md bg-amber-50 p-3 text-sm text-amber-800">
                    Privileged roles must enrol in multi-factor authentication.
                </p>
            )}
            <AccountStatusControl account={account} permissions={permissions} self={self} />
            {details && (
                <section className="space-y-3 border-t border-ink-100 pt-4">
                    <h3 className="font-semibold">Assigned permissions</h3>
                    <p className="text-ink-500">Current roles and their scope</p>
                    {!details.grants.length && <p>No roles assigned.</p>}
                    <ul className="divide-y">
                        {details.grants.map((grant) => (
                            <li key={grant.id} className="py-3">
                                <strong>{roleLabel(grant.role)}</strong>{' '}
                                <span className="badge bg-ink-50 text-ink-700">{grant.scope}</span>
                                <p className="my-2 text-sm text-ink-600">
                                    {grant.permissions.map(permissionLabel).join(', ')}
                                </p>
                                {details.editable && (
                                    <Form action={grant.revoke_href} method="delete">
                                        {({ processing }) => (
                                            <Button
                                                className="h-auto min-h-9 max-w-full whitespace-normal break-words"
                                                variant="destructive"
                                                disabled={processing}
                                            >
                                                Revoke {roleLabel(grant.role)} for {grant.scope}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                    {!details.editable && (
                        <p className="text-sm text-ink-600">
                            You can view this account&apos;s roles and permissions but cannot change them.
                        </p>
                    )}
                    {details.editable && (
                        <GrantAccess
                            framed={false}
                            path={details.grants_href}
                            referenceHrefs={details.reference_hrefs}
                            roles={details.roles}
                        />
                    )}
                </section>
            )}
        </Drawer>
    );
}
