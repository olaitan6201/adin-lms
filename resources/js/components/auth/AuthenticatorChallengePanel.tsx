import { Form } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { AuthenticatorSetupPanel, type AuthenticatorSetup } from './AuthenticatorSetupPanel';

type AuthenticatorChallengePanelProps = {
    stage: 'setup' | 'challenge';
    setup: AuthenticatorSetup | null;
};

function submitLabel(isSetup: boolean, processing: boolean): string {
    if (processing) {
        return isSetup ? 'Confirming…' : 'Verifying…';
    }

    return isSetup ? 'Confirm code' : 'Verify code';
}

export function AuthenticatorChallengePanel({ stage, setup }: AuthenticatorChallengePanelProps) {
    const isSetup = stage === 'setup' && setup !== null;

    return (
        <>
            {isSetup && setup && <AuthenticatorSetupPanel setup={setup} />}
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
                            Enter the current six-digit code from your authenticator app, including any leading
                            zero.
                        </p>
                        <SubmitButton processing={processing}>
                            {submitLabel(isSetup, processing)}
                        </SubmitButton>
                    </>
                )}
            </Form>
        </>
    );
}
