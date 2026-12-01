import { Link } from '@inertiajs/react';
import { buttonVariants } from '@/components/ui/button';
import { cn } from 'cn';
import { Badge } from '@/components/ui/data-display/Badge';
import { PersonAvatar } from './PersonAvatar';
import { roleLabel, scopeLabel, statusLabel } from './labels';
import type { AccountStatus, AccountSummary, RoleRef } from './types';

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
                <Badge key={code} tone={code === 'super_admin' ? 'emerald' : 'slate'}>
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
        <div className="flex items-center gap-2.5">
            <PersonAvatar account={account} />
            <div className="min-w-0">
                <p className="truncate text-[13px] font-medium text-ink-800">{account.full_name}</p>
                <p className="truncate text-[11px] text-ink-400">{account.identifier}</p>
            </div>
        </div>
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

export function AccountRow({ account, showRole, detailsHref }: {
    account: AccountSummary;
    showRole: boolean;
    detailsHref: string;
}) {
    return (
        <tr>
            <td>
                <AccountIdentity account={account} />
            </td>
            {showRole && (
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
            <td className="text-right">
                <Link
                    className={cn(buttonVariants({ variant: 'outline', size: 'sm' }))}
                    href={detailsHref}
                    only={['access']}
                    preserveScroll
                    preserveState
                    aria-label={`Details for ${account.full_name}`}
                >
                    Details
                </Link>
            </td>
        </tr>
    );
}
