import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/data-display/Badge';
import { AccountStatusControl } from './AccountStatusControl';
import { roleLabel, scopeLabel, statusLabel } from './labels';
import type { AccountStatus, AccountSummary, PeoplePermissions, RoleRef } from './types';

const statusTones: Record<AccountStatus, string> = {
    active: 'emerald',
    suspended: 'rose',
    disabled: 'slate',
};

export function StatusBadge({ status }: { status: AccountStatus }) {
    return <Badge tone={statusTones[status]}>{statusLabel(status)}</Badge>;
}

export function RoleChips({ roles }: { roles?: RoleRef[] }) {
    if (!roles?.length) {
        return <span className="text-ink-500">No roles granted</span>;
    }

    const counts = new Map<string, number>();
    for (const role of roles) {
        counts.set(role.code, (counts.get(role.code) ?? 0) + 1);
    }

    const codes = [...counts.keys()];
    const shown = codes.slice(0, 2);
    const remaining = codes.length - shown.length;

    return (
        <div className="flex flex-wrap gap-1.5">
            {shown.map((code) => (
                <Badge key={code}>
                    {roleLabel(code)}
                    {(counts.get(code) ?? 0) > 1 && ` ×${counts.get(code)}`}
                </Badge>
            ))}
            {remaining > 0 && <Badge>+{remaining} more</Badge>}
            <ul className="sr-only">
                {roles.map((role, index) => (
                    <li key={`${role.code}-${index}`}>
                        {roleLabel(role.code)}, {scopeLabel(role.scope)}
                    </li>
                ))}
            </ul>
        </div>
    );
}

export function AccountIdentity({ account }: { account: AccountSummary }) {
    return (
        <>
            <strong>{account.full_name}</strong>
            <div className="text-xs text-ink-500 wrap-anywhere">{account.email}</div>
        </>
    );
}

export function AccountUnit({ account }: { account: AccountSummary }) {
    if (!account.unit) {
        return <span className="text-ink-500">No scope granted</span>;
    }

    return <span className="text-[13px] text-ink-600">{account.unit}</span>;
}

export function MfaStanding({ enrolled }: { enrolled: boolean }) {
    return enrolled
        ? <Badge tone="emerald">Enrolled</Badge>
        : <Badge tone="amber">Not enrolled</Badge>;
}

export function LastActive({ elapsed }: { elapsed: string }) {
    if (!elapsed) {
        return <span className="text-ink-500">Never signed in</span>;
    }

    return <span className="text-[13px] text-ink-500">{elapsed}</span>;
}

export function AccountActions({ account, permissions, self }: {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
}) {
    return (
        <div className="space-y-2">
            {permissions.inspect_roles && account.access_href && (
                <p>
                    <Link
                        className="inline-flex min-h-6 items-center text-primary underline underline-offset-4"
                        href={account.access_href}
                        aria-label={`Roles and permissions for ${account.full_name}`}
                    >
                        Roles and permissions
                    </Link>
                </p>
            )}
            <AccountStatusControl account={account} permissions={permissions} self={self} />
        </div>
    );
}

export function AccountRow({ account, permissions, self }: {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
}) {
    return (
        <tr>
            <td>
                <AccountIdentity account={account} />
            </td>
            {permissions.inspect_roles && (
                <td>
                    <RoleChips roles={account.roles} />
                </td>
            )}
            <td>
                <AccountUnit account={account} />
            </td>
            <td>
                <MfaStanding enrolled={account.mfa} />
            </td>
            <td>
                <LastActive elapsed={account.last_active} />
            </td>
            <td>
                <StatusBadge status={account.status} />
            </td>
            <td>
                <AccountActions account={account} permissions={permissions} self={self} />
            </td>
        </tr>
    );
}