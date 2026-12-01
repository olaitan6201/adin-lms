import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { ConfirmDialog } from '@/components/ui/overlays/ConfirmDialog';
import { Note } from '@/components/ui/feedback/Note';
import { Badge } from '@/components/ui/data-display/Badge';
import { AccountIdentityCard } from './AccountIdentityCard';
import { AccountPermissionsModal } from './AccountPermissionsModal';
import { StatusBadge } from './AccountRow';
import { AccountStatusControl } from './AccountStatusControl';
import { InitialsAvatar } from './PersonAvatar';
import { roleLabel, scopeLabel } from './labels';
import type { AccessDetails, AccountSession, AccountSummary, PeoplePermissions } from './types';

function SessionsCard({ details, canRevoke }: {
    details: AccessDetails;
    canRevoke: boolean;
}) {
    const [pending, setPending] = useState<AccountSession | null>(null);

    return (
        <RegistryPanel title="Active sessions" subtitle="Revoke any session that should no longer be valid">
            {details.sessions.length ? (
                <ul className="divide-y divide-ink-100">
                    {details.sessions.map((session) => (
                        <li key={session.id} className="flex items-center justify-between gap-3 py-3">
                            <div>
                                <p className="text-[13px] font-medium text-ink-800">
                                    {session.seen === '' ? 'Not seen yet' : `Last seen ${session.seen}`}
                                </p>
                                <p className="mt-0.5 text-xs text-ink-500">Expires {session.expires}</p>
                            </div>
                            {session.current ? (
                                <Badge tone="emerald">Current</Badge>
                            ) : canRevoke ? (
                                <Button
                                    type="button"
                                    variant="outline"
                                    size="sm"
                                    onClick={() => setPending(session)}
                                >
                                    Revoke
                                </Button>
                            ) : null}
                        </li>
                    ))}
                </ul>
            ) : (
                <p>No active sessions.</p>
            )}
            {pending && (
                <ConfirmDialog
                    title="Revoke session"
                    message="The session ends now and its device must sign in again."
                    confirmLabel="Revoke session"
                    onConfirm={() => {
                        setPending(null);
                        router.delete(pending.revoke_href);
                    }}
                    close={() => setPending(null)}
                />
            )}
        </RegistryPanel>
    );
}

/**
 * The person drawer for one account: the editable identity card with its role and idle
 * logout controls, the status action beside the badges, real sessions with revoke, and
 * the read-only permission detail in its own modal.
 */
export function AccountDetailsDrawer({ account, permissions, self, details, idleMinutes, close }: {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
    details: AccessDetails | null;
    idleMinutes: number;
    close: () => void;
}) {
    const [permissionsOpen, showPermissions] = useState(false);
    const role = account.roles?.[0];
    const subtitle = role
        ? `${roleLabel(role.code)} · ${account.unit ?? scopeLabel(role.scope)}`
        : account.email;
    const editable = details?.editable ?? false;

    return (
        <Drawer
            title={account.full_name}
            subtitle={subtitle}
            leading={<InitialsAvatar name={account.full_name} large />}
            close={close}
            wrapTabFocus
            footer={(
                <>
                    <Button type="button" variant="outline" onClick={close}>
                        Close
                    </Button>
                    {editable && (
                        <Button form="account-record">
                            Save changes
                        </Button>
                    )}
                </>
            )}
        >
            <div className="flex flex-wrap items-start justify-between gap-2">
                <div className="flex flex-wrap gap-2">
                    {role && (
                        <Badge tone={role.code === 'super_admin' ? 'emerald' : 'slate'}>
                            {roleLabel(role.code)}
                        </Badge>
                    )}
                    {account.mfa
                        ? <Badge tone="emerald">MFA enrolled</Badge>
                        : <Badge tone="amber">MFA not enrolled</Badge>}
                    <StatusBadge status={account.status} />
                    {details && <Badge tone="slate">Sessions: {details.session_count}</Badge>}
                </div>
                <AccountStatusControl account={account} permissions={permissions} self={self} />
            </div>
            <RegistryPanel title="Identity">
                <AccountIdentityCard account={account} details={details} idleMinutes={idleMinutes} />
            </RegistryPanel>
            {details && <SessionsCard details={details} canRevoke={permissions.revoke_sessions} />}
            <Note tone="amber">
                Privileged roles must enrol in multi-factor authentication. Password recovery resets
                the secret and revokes every active session.
            </Note>
            {details && (
                <Button
                    type="button"
                    variant="outline"
                    className="h-auto min-h-9 max-w-full whitespace-normal text-start"
                    onClick={() => showPermissions(true)}
                >
                    Assigned permissions
                </Button>
            )}
            {permissionsOpen && details && (
                <AccountPermissionsModal grants={details.grants} close={() => showPermissions(false)} />
            )}
        </Drawer>
    );
}
