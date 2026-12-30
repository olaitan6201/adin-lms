import { Form, Head, Link } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { RecordHeading, RecordPanel } from '@/components/shared/records/WorkspaceRecord';
import { ActiveSessions, type ActiveSessionRow } from './ActiveSessions';
import { ProfileSecurity } from './ProfileSecurity';

type ProfileProps = {
    sharedProgressUrl: string | null;
    guardianPermissionsUrl: string | null;
    activeSessions: {
        sessions: ActiveSessionRow[];
        previous: string | null;
        next: string | null;
    } | null;
    profile: {
        full_name: string;
        email: string;
    };
    security: {
        mfaMethod: 'authenticator' | 'email' | null;
        mfaActive: boolean;
        backupCodesRemaining: number;
        canRegenerate: boolean;
        newBackupCodes: string[] | null;
    };
};

export default function Profile({
    profile,
    sharedProgressUrl,
    guardianPermissionsUrl,
    activeSessions,
    security,
}: ProfileProps) {
    return (
        <main className="space-y-6">
            <Head title="My profile" />
            <RecordHeading
                area="My account"
                title="My profile"
                description="Manage your identity and access your learning records."
            />
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <RecordPanel title="Account details" description="Update the name shown on your learning portal profile.">
                    <dl className="border-b border-border pb-4">
                        <dt className="text-sm text-muted-foreground">Sign-in email</dt>
                        <dd className="break-all font-semibold">{profile.email}</dd>
                    </dl>
                    <Form action="/profile" method="patch" className="grid gap-3">
                        {({ errors, processing, recentlySuccessful }) => (
                            <>
                                <PortalField
                                    label="Full name"
                                    name="full_name"
                                    autoComplete="name"
                                    defaultValue={profile.full_name}
                                    required
                                    maxLength={191}
                                    error={errors.full_name}
                                />
                                <SubmitButton processing={processing}>Save profile</SubmitButton>
                                <p className="empty:hidden" role="status">
                                    {recentlySuccessful ? 'Profile saved.' : ''}
                                </p>
                            </>
                        )}
                    </Form>
                </RecordPanel>
                <RecordPanel title="Learning records">
                    {sharedProgressUrl && (
                        <Link className="font-medium text-primary underline underline-offset-4" href={sharedProgressUrl}>
                            Shared progress
                        </Link>
                    )}
                    {guardianPermissionsUrl && (
                        <Link
                            className="font-medium text-primary underline underline-offset-4"
                            href={guardianPermissionsUrl}
                        >
                            Manage guardian permissions
                        </Link>
                    )}
                </RecordPanel>
            </div>
            {security.mfaActive && (
                <ProfileSecurity
                    mfaMethod={security.mfaMethod}
                    backupCodesRemaining={security.backupCodesRemaining}
                    canRegenerate={security.canRegenerate}
                    newBackupCodes={security.newBackupCodes}
                />
            )}
            {activeSessions && (
                <ActiveSessions
                    sessions={activeSessions.sessions}
                    previous={activeSessions.previous}
                    next={activeSessions.next}
                />
            )}
        </main>
    );
}
