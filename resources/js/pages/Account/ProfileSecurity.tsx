import { Form } from '@inertiajs/react';
import { RecordPanel } from '@/components/shared/records/WorkspaceRecord';
import { SubmitButton } from '@/components/forms/PortalForm';

type MfaMethod = 'authenticator' | 'email';

export type ProfileSecurityProps = {
    mfaMethod: MfaMethod | null;
    backupCodesRemaining: number;
    canRegenerate: boolean;
    newBackupCodes: string[] | null;
};

const methodLabels: Record<MfaMethod, string> = {
    authenticator: 'Authenticator app',
    email: 'Email code',
};

function methodDescription(method: MfaMethod): string {
    if (method === 'email') {
        return 'Manage the backup codes used to recover access if your email inbox is unavailable.';
    }

    return 'Manage the backup codes used to recover access if your authenticator app is unavailable.';
}

function verificationCopy(method: MfaMethod): string {
    if (method === 'email') {
        return 'Verify with an emailed code in this session before replacing your backup codes.';
    }

    return 'Verify with your authenticator in this session before replacing your backup codes.';
}

export function ProfileSecurity({
    mfaMethod,
    backupCodesRemaining,
    canRegenerate,
    newBackupCodes,
}: ProfileSecurityProps) {
    if (mfaMethod === null) {
        return null;
    }

    const methodLabel = methodLabels[mfaMethod];

    return (
        <RecordPanel title="Sign-in security" description={methodDescription(mfaMethod)}>
            {newBackupCodes && (
                <section
                    className="grid gap-2 rounded-lg border border-ink-200 bg-ink-100 p-4"
                    aria-labelledby="new-backup-codes-heading"
                >
                    <h3 id="new-backup-codes-heading" className="text-sm font-semibold text-ink-900">
                        Your new backup codes
                    </h3>
                    <p role="status" className="text-sm leading-relaxed text-ink-600">
                        Save these codes now. They will not be shown again, and your previous backup codes no longer
                        work.
                    </p>
                    <ol className="grid gap-2 sm:grid-cols-2" aria-label="New backup codes">
                        {newBackupCodes.map((code) => (
                            <li key={code}>
                                <code className="block rounded-md border border-ink-200 bg-white px-2 py-1.5 font-mono text-sm tracking-wide text-ink-900">
                                    {code}
                                </code>
                            </li>
                        ))}
                    </ol>
                </section>
            )}
            <p className="text-sm text-ink-600">
                Sign-in method: <strong>{methodLabel}</strong>.
            </p>
            <p className="text-sm text-ink-600">
                Backup codes available: <strong>{backupCodesRemaining} of 10</strong>.
            </p>
            {canRegenerate ? (
                <Form action="/security/backup-codes/regenerate" method="post" className="grid gap-3">
                    {({ processing }) => (
                        <>
                            <p className="text-sm leading-relaxed text-ink-600">
                                Replacing your backup codes immediately invalidates every existing code. A new set is
                                shown once after replacing.
                            </p>
                            <SubmitButton processing={processing}>
                                {processing ? 'Replacing…' : 'Replace backup codes'}
                            </SubmitButton>
                        </>
                    )}
                </Form>
            ) : (
                <p className="text-sm leading-relaxed text-ink-600">
                    {verificationCopy(mfaMethod)}
                </p>
            )}
        </RecordPanel>
    );
}
