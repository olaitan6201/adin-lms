import { useId } from 'react';
import { Button } from '@/components/ui/button';
import { Checkbox } from '@/components/ui/checkbox';
import { Field, FieldContent, FieldError, FieldLabel } from '@/components/ui/field';
import { Form, Head, Link } from '@inertiajs/react';
import { SubmitButton } from '@/components/forms/PortalForm';
import { AccountTask } from '@/components/auth/AccountTask';

type BackupCodesProps = {
    codes: string[];
    expiresAt: string;
    account: string;
};

const expiryFormat = new Intl.DateTimeFormat(undefined, { dateStyle: 'medium', timeStyle: 'short' });

export default function BackupCodes({ codes, expiresAt, account }: BackupCodesProps) {
    const acknowledgeId = useId();
    return (
        <AccountTask
            context="Account security"
            title="Save your backup codes"
            introduction="Store these single-use codes somewhere safe. They are shown once and let you recover access if your authenticator app or email code is unavailable."
        >
            <Head title="Save your backup codes">
                <meta name="referrer" content="no-referrer" />
            </Head>
            <section
                className="grid gap-3 rounded-lg border border-ink-200 bg-ink-100 p-4"
                aria-labelledby="backup-codes-heading"
            >
                <h2 id="backup-codes-heading" className="text-sm font-semibold text-ink-900">
                    Your backup codes
                </h2>
                <p className="text-sm leading-relaxed text-ink-600">
                    Each code works once. Account: {account}. If you do not confirm them, these codes expire at{' '}
                    {expiryFormat.format(new Date(expiresAt))}.
                </p>
                <ol className="grid gap-2 sm:grid-cols-2" aria-label="Backup codes">
                    {codes.map((code) => (
                        <li key={code}>
                            <code className="block rounded-md border border-ink-200 bg-white px-2 py-1.5 font-mono text-sm tracking-wide text-ink-900">
                                {code}
                            </code>
                        </li>
                    ))}
                </ol>
            </section>
            <Form action="/security/backup-codes" method="post" className="grid gap-4">
                {({ errors, processing }) => (
                    <>
                        <Field orientation="horizontal" data-invalid={errors.acknowledged ? true : undefined}>
                            <Checkbox
                                id={acknowledgeId}
                                name="acknowledged"
                                value="1"
                                required
                                aria-invalid={errors.acknowledged ? true : undefined}
                                aria-describedby={errors.acknowledged ? `${acknowledgeId}-error` : undefined}
                            />
                            <FieldContent>
                                <FieldLabel htmlFor={acknowledgeId} data-required="true">
                                    I have saved these backup codes somewhere safe.
                                </FieldLabel>
                                <FieldError id={`${acknowledgeId}-error`} role="alert">
                                    {errors.acknowledged}
                                </FieldError>
                            </FieldContent>
                        </Field>
                        <SubmitButton processing={processing}>
                            {processing ? 'Confirming…' : 'Confirm and continue'}
                        </SubmitButton>
                    </>
                )}
            </Form>
            <div className="auth-help">
                <p>
                    You must confirm that you saved these codes before entering the workspace. If the display expires,
                    verify your sign-in code again to issue a new set.
                </p>
            </div>
            <Button asChild variant="outline" className="w-full">
                <Link href="/logout" method="post" as="button">
                    Sign out
                </Link>
            </Button>
        </AccountTask>
    );
}
