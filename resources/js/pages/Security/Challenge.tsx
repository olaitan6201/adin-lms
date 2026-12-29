import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Form, Head, Link, usePage } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { AccountTask } from '@/components/auth/AccountTask';
import { AuthenticatorSetupPanel, type AuthenticatorSetup } from '@/components/auth/AuthenticatorSetupPanel';
import { BackupCodeChallengeForm } from '@/components/auth/BackupCodeChallengeForm';

type ChallengeProps = {
    stage: 'challenge' | 'setup';
    setup: AuthenticatorSetup | null;
    notice: string | null;
};

type SharedErrors = {
    errors?: Record<string, string>;
};

export default function Challenge({ stage, setup, notice }: ChallengeProps) {
    const { errors } = usePage<SharedErrors>().props;
    const isSetup = stage === 'setup' && setup !== null;
    const [useBackupCode, setUseBackupCode] = useState(Boolean(errors?.backup_code));
    const showBackupCode = !isSetup && useBackupCode;
    const title = isSetup ? 'Set up your authenticator' : showBackupCode ? 'Use a backup code' : 'Verify your sign-in';
    const introduction = isSetup
        ? 'Add this account to an authenticator app, then enter the six-digit code it shows to finish securing your sign-in.'
        : showBackupCode
          ? 'Enter one of the single-use backup codes you saved to recover access.'
          : 'Open your authenticator app to finish signing in.';

    return (
        <AccountTask context="Account security" title={title} introduction={introduction}>
            <Head title={title}>
                <meta name="referrer" content="no-referrer" />
            </Head>
            {notice && (
                <p className="auth-status" role="status">
                    {notice}
                </p>
            )}
            {isSetup && setup && <AuthenticatorSetupPanel setup={setup} />}
            {showBackupCode ? (
                <BackupCodeChallengeForm />
            ) : (
                <Form
                    action="/security/challenge"
                    method="post"
                    resetOnError={['code']}
                    className="grid gap-4"
                >
                    {({ errors: formErrors, processing }) => (
                        <>
                            <PortalField
                                label={isSetup ? 'Six-digit confirmation code' : 'Authenticator code'}
                                name="code"
                                type="text"
                                inputMode="numeric"
                                pattern="[0-9]{6}"
                                maxLength={6}
                                required
                                autoComplete="one-time-code"
                                aria-describedby="code-help"
                                error={formErrors.code}
                            />
                            <p id="code-help" className="-mt-3 text-xs leading-relaxed text-ink-500">
                                Enter the current six-digit code from your authenticator app, including any leading
                                zero.
                            </p>
                            <SubmitButton processing={processing}>
                                {processing ? (isSetup ? 'Confirming…' : 'Verifying…') : isSetup ? 'Confirm code' : 'Verify code'}
                            </SubmitButton>
                        </>
                    )}
                </Form>
            )}
            {!isSetup && (
                <Button
                    type="button"
                    variant="outline"
                    className="w-full"
                    onClick={() => setUseBackupCode(!useBackupCode)}
                >
                    {useBackupCode ? 'Use an authenticator code instead' : 'Use a backup code instead'}
                </Button>
            )}
            {!isSetup && (
                <div className="auth-help">
                    <p>If you no longer have access to your authenticator or backup codes, contact ICT for an assisted reset.</p>
                </div>
            )}
            <Button asChild variant="outline" className="w-full">
                <Link href="/logout" method="post" as="button">
                    Sign out
                </Link>
            </Button>
        </AccountTask>
    );
}
