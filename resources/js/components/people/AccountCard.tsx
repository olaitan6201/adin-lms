import type { ReactNode } from 'react';
import {
    AccountActions,
    AccountIdentity,
    AccountUnit,
    LastActive,
    MfaStanding,
    RoleChips,
    StatusBadge,
} from './AccountRow';
import type { AccountSummary, PeoplePermissions } from './types';

function CardSection({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div>
            <dt className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink-500">{label}</dt>
            <dd className="mt-1">{children}</dd>
        </div>
    );
}

export function AccountCard({ account, permissions, self }: {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
}) {
    return (
        <li className="rounded-md border border-ink-100 p-4">
            <dl className="space-y-3">
                <CardSection label="Account">
                    <AccountIdentity account={account} />
                </CardSection>
                {permissions.inspect_roles && (
                    <CardSection label="Roles">
                        <RoleChips roles={account.roles} />
                    </CardSection>
                )}
                <CardSection label="Unit">
                    <AccountUnit account={account} />
                </CardSection>
                <CardSection label="MFA">
                    <MfaStanding enrolled={account.mfa} />
                </CardSection>
                <CardSection label="Last active">
                    <LastActive elapsed={account.last_active} />
                </CardSection>
                <CardSection label="Status">
                    <StatusBadge status={account.status} />
                </CardSection>
                <CardSection label="Actions">
                    <AccountActions account={account} permissions={permissions} self={self} />
                </CardSection>
            </dl>
        </li>
    );
}