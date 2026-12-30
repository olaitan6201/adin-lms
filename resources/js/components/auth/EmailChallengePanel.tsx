import { useEffect, useState } from 'react';
import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';

export type EmailChallengeState = {
    address: string;
    sent: boolean;
    expires_at: string | null;
    resend_available_in: number;
};

type EmailChallengePanelProps = {
    stage: 'setup' | 'challenge';
    email: EmailChallengeState;
    codeError?: string;
    resendError?: string;
};

const expiryFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });

function deliveryStatus(email: EmailChallengeState, secondsRemaining: number): string {
    if (!email.sent && secondsRemaining > 0) {
        return 'No code has been sent yet. You can request one when the timer reaches zero.';
    }

    if (!email.sent) {
        return 'No code has been sent yet. Request a code to receive your six-digit email code.';
    }

    if (email.expires_at === null) {
        return 'A code was requested recently. If it has not arrived, request another code when the timer allows.';
    }

    return `Your code expires at ${expiryFormat.format(new Date(email.expires_at))}.`;
}

function resendLabel(processing: boolean, secondsRemaining: number): string {
    if (processing) {
        return 'Sending…';
    }

    if (secondsRemaining > 0) {
        return `Resend available in ${secondsRemaining}s`;
    }

    return 'Resend email code';
}

function submitLabel(stage: 'setup' | 'challenge', processing: boolean): string {
    if (processing) {
        return 'Verifying…';
    }

    return stage === 'setup' ? 'Confirm email code' : 'Verify email code';
}

export function EmailChallengePanel({ stage, email, codeError, resendError }: EmailChallengePanelProps) {
    const [secondsRemaining, setSecondsRemaining] = useState(email.resend_available_in);
    const heading = stage === 'setup' ? 'Confirm your email address' : 'Check your email';

    useEffect(() => {
        if (email.resend_available_in <= 0) {
            return undefined;
        }

        let remaining = email.resend_available_in;
        const timer = window.setInterval(() => {
            remaining -= 1;
            setSecondsRemaining(Math.max(0, remaining));
            if (remaining <= 0) {
                window.clearInterval(timer);
            }
        }, 1000);

        return () => {
            window.clearInterval(timer);
        };
    }, [email.resend_available_in]);

    return (
        <section className="grid gap-4" aria-labelledby="email-challenge-heading">
            <div className="grid gap-1 rounded-lg border border-ink-200 bg-ink-100 p-4">
                <h2 id="email-challenge-heading" className="text-sm font-semibold text-ink-900">
                    {heading}
                </h2>
                <p className="text-sm leading-relaxed text-ink-600">
                    Email address: <strong className="break-all">{email.address}</strong>
                </p>
                <p className="text-sm leading-relaxed text-ink-600">{deliveryStatus(email, secondsRemaining)}</p>
            </div>
            <Form
                action="/security/challenge/email-code"
                method="post"
                resetOnError={['code']}
                className="grid gap-4"
            >
                {({ processing }) => (
                    <>
                        <PortalField
                            label="Email code"
                            name="code"
                            type="text"
                            inputMode="numeric"
                            pattern="[0-9]{6}"
                            maxLength={6}
                            required
                            autoComplete="one-time-code"
                            aria-describedby="email-code-help"
                            error={codeError}
                        />
                        <p id="email-code-help" className="-mt-3 text-xs leading-relaxed text-ink-500">
                            Enter the six-digit code from the email, including any leading zero.
                        </p>
                        <SubmitButton processing={processing}>
                            {submitLabel(stage, processing)}
                        </SubmitButton>
                    </>
                )}
            </Form>
            <Form
                action="/security/challenge/email-code/send"
                method="post"
                className="grid gap-2"
            >
                {({ processing }) => (
                    <Button
                        type="submit"
                        variant="outline"
                        className="w-full"
                        disabled={processing || secondsRemaining > 0}
                    >
                        {resendLabel(processing, secondsRemaining)}
                    </Button>
                )}
            </Form>
            {resendError && (
                <p className="auth-error" role="alert">
                    {resendError}
                </p>
            )}
        </section>
    );
}
