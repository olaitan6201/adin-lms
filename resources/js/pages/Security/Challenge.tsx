import { Button } from '@/components/ui/button';
import { Form, Head, Link } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { AccountTask } from '@/components/auth/AccountTask';

type AuthenticatorSetup = {
    secret: string;
    key: string;
    uri: string;
    account: string;
    issuer: string;
};

type ChallengeProps = {
    stage: 'challenge' | 'setup';
    setup: AuthenticatorSetup | null;
};

export default function Challenge({ stage, setup }: ChallengeProps) {
    const isSetup = stage === 'setup' && setup !== null;
    const title = isSetup ? 'Set up your authenticator' : 'Verify your sign-in';
    const introduction = isSetup
        ? 'Add this account to an authenticator app, then enter the six-digit code it shows to finish securing your sign-in.'
        : 'Open your authenticator app to finish signing in.';

    return (
        <AccountTask context="Account security" title={title} introduction={introduction}>
            <Head title={title}>
                <meta name="referrer" content="no-referrer" />
            </Head>
            {isSetup && (
                <section
                    className="grid gap-3 rounded-lg border border-ink-200 bg-ink-100 p-4"
                    aria-labelledby="setup-heading"
                >
                    <h2 id="setup-heading" className="text-sm font-semibold text-ink-900">
                        Add an authenticator app
                    </h2>
                    <p className="text-sm leading-relaxed text-ink-600">
                        Enter this setup key manually, or use the setup link below if your authenticator app accepts
                        it.
                    </p>
                    <div className="grid gap-1">
                        <p className="text-xs font-semibold uppercase tracking-wide text-ink-500">Setup key</p>
                        <code className="break-all font-mono text-lg font-semibold tracking-[0.08em] text-ink-900">
                            {setup.key}
                        </code>
                    </div>
                    <div className="grid gap-1">
                        <p className="text-xs font-semibold uppercase tracking-wide text-ink-500">Setup link</p>
                        <code className="break-all font-mono text-xs leading-relaxed text-ink-700">{setup.uri}</code>
                    </div>
                    <p className="text-xs leading-relaxed text-ink-500">
                        Account: {setup.issuer} ({setup.account}). This setup key expires in 15 minutes; if it
                        expires, reload this page to get a new one.
                    </p>
                </section>
            )}
            <Form
                action="/security/challenge"
                method="post"
                resetOnError={['code']}
                className="grid gap-4"
            >
                {({ errors, processing }) => (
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
                            error={errors.code}
                        />
                        <p id="code-help" className="-mt-3 text-xs leading-relaxed text-ink-500">
                            Enter the current six-digit code from your authenticator app, including any leading zero.
                        </p>
                        <SubmitButton processing={processing}>
                            {processing ? (isSetup ? 'Confirming…' : 'Verifying…') : isSetup ? 'Confirm code' : 'Verify code'}
                        </SubmitButton>
                    </>
                )}
            </Form>
            {!isSetup && (
                <div className="auth-help">
                    <p>If you no longer have access to your authenticator, contact ICT for an assisted reset.</p>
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
