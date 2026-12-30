import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Head, Link, usePage } from '@inertiajs/react';
import { AccountTask } from '@/components/auth/AccountTask';
import type { AuthenticatorSetup } from '@/components/auth/AuthenticatorSetupPanel';
import { AuthenticatorChallengePanel } from '@/components/auth/AuthenticatorChallengePanel';
import { BackupCodeChallengeForm } from '@/components/auth/BackupCodeChallengeForm';
import { EmailChallengePanel, type EmailChallengeState } from '@/components/auth/EmailChallengePanel';
import { MethodChoicePanel } from '@/components/auth/MethodChoicePanel';
import {
    backupToggleLabel,
    pageCopy,
    recoveryHelp,
    type ChallengeStage,
    type MfaMethod,
} from '@/components/auth/challengeCopy';

type ChallengeProps = {
    stage: ChallengeStage;
    method: MfaMethod | null;
    setup: AuthenticatorSetup | null;
    email: EmailChallengeState | null;
    notice: string | null;
};

type SharedErrors = {
    errors?: Record<string, string>;
};

export default function Challenge({ stage, method, setup, email, notice }: ChallengeProps) {
    const { errors } = usePage<SharedErrors>().props;
    const [useBackupCode, setUseBackupCode] = useState(Boolean(errors?.backup_code));
    const isChoose = stage === 'choose' || method === null;
    const isSetup = stage === 'setup';
    const showBackupCode = !isChoose && !isSetup && useBackupCode;
    const { title, introduction } = pageCopy(stage, method, showBackupCode);
    const panelStage = stage === 'setup' ? 'setup' : 'challenge';

    function toggleBackupCode() {
        setUseBackupCode((current) => !current);
    }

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
            {isChoose && <MethodChoicePanel />}
            {!isChoose && showBackupCode && <BackupCodeChallengeForm />}
            {!isChoose && !showBackupCode && method === 'authenticator' && (
                <AuthenticatorChallengePanel stage={panelStage} setup={setup} />
            )}
            {!isChoose && !showBackupCode && method === 'email' && email && (
                <EmailChallengePanel
                    key={`${email.resend_available_in}-${email.expires_at ?? 'none'}`}
                    stage={panelStage}
                    email={email}
                    codeError={errors?.code}
                    resendError={errors?.email_code}
                />
            )}
            {!isChoose && !showBackupCode && method === 'email' && !email && (
                <p className="auth-error" role="alert">
                    We could not load your email code details. Reload this page or contact ICT for help.
                </p>
            )}
            {!isChoose && !isSetup && method !== null && (
                <Button
                    type="button"
                    variant="outline"
                    className="w-full"
                    onClick={toggleBackupCode}
                >
                    {backupToggleLabel(method, useBackupCode)}
                </Button>
            )}
            {!isChoose && !isSetup && method !== null && (
                <div className="auth-help">
                    <p>{recoveryHelp(method)}</p>
                </div>
            )}
            {isChoose && (
                <div className="auth-help">
                    <p>
                        If you are unsure which option to choose, contact ICT before continuing. If you lose access
                        to your chosen method or backup codes later, contact ICT for an assisted reset.
                    </p>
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
