import { Form } from '@inertiajs/react';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { roleLabel } from './labels';
import type { PendingInvitation } from './types';

function expiryLabel(expiresAt: string): string {
    return new Date(expiresAt).toLocaleDateString(undefined, { dateStyle: 'medium' });
}

export function PendingInvitationsPanel({ invitations }: { invitations: PendingInvitation[] }) {
    if (!invitations.length) {
        return null;
    }

    return (
        <RegistryPanel
            title="Pending invitations"
            subtitle="Invitations awaiting acceptance. Resending replaces any earlier link for the same email."
            headingId="people-invitations"
        >
            <RegistryTable
                title="Pending and expired invitations"
                columns={['Recipient', 'Role', 'Expires', 'Status', { label: 'Actions', width: '170px' }]}
            >
                {invitations.map((invitation) => (
                    <tr key={invitation.id}>
                        <td>
                            <p className="font-medium text-ink-800">{invitation.full_name}</p>
                            <p className="text-[12px] text-ink-500">{invitation.email}</p>
                        </td>
                        <td>{roleLabel(invitation.role)}</td>
                        <td>
                            <time dateTime={invitation.expires_at}>{expiryLabel(invitation.expires_at)}</time>
                        </td>
                        <td>
                            <Badge tone={invitation.status === 'expired' ? 'rose' : 'amber'}>
                                {invitation.status === 'expired' ? 'Expired' : 'Pending'}
                            </Badge>
                        </td>
                        <td className="text-right">
                            <Form action={invitation.resend_href} method="post">
                                {({ processing, errors }) => (
                                    <div className="grid justify-items-end gap-1">
                                        <button
                                            type="submit"
                                            className="btn btn-outline btn-sm"
                                            disabled={processing}
                                            aria-label={`Resend invitation for ${invitation.email}`}
                                        >
                                            {processing ? 'Resending…' : 'Resend invitation'}
                                        </button>
                                        {errors.invitation && (
                                            <p role="alert" className="text-sm text-rose-700">
                                                {errors.invitation}
                                            </p>
                                        )}
                                    </div>
                                )}
                            </Form>
                        </td>
                    </tr>
                ))}
            </RegistryTable>
        </RegistryPanel>
    );
}
