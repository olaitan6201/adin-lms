import { Form, Head, Link } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { AccountTask } from '@/components/auth/AccountTask';

const minimumPasswordLength = 12;

type AcceptInvitationProps = {
    invalid: boolean;
    full_name?: string;
    email?: string;
    role?: string;
    accept_href?: string;
};

export default function AcceptInvitation({
    invalid,
    full_name: fullName,
    email,
    role,
    accept_href: acceptHref,
}: AcceptInvitationProps) {
    if (invalid) {
        return (
            <AccountTask
                context="Invitation"
                title="This invitation is no longer valid"
                introduction="The invitation link has expired or was already accepted. Ask your administrator to send a new one."
            >
                <Head title="Invitation expired" />
                <Link href="/login" className="auth-link justify-self-start">
                    Go to sign in
                </Link>
            </AccountTask>
        );
    }

    return (
        <AccountTask
            context="Invitation"
            title="Accept your invitation"
            introduction={`${fullName} joins ${role}. Set the password for ${email} to activate the account.`}
        >
            <Head title="Accept invitation">
                <meta name="referrer" content="no-referrer" />
            </Head>
            <Form
                action={acceptHref ?? ''}
                method="post"
                className="grid gap-4"
                resetOnError={['password', 'password_confirmation']}
            >
                {({ errors, processing }) => (
                    <>
                        <PortalField
                            label="New password"
                            name="password"
                            type="password"
                            autoComplete="new-password"
                            minLength={minimumPasswordLength}
                            aria-describedby="password-help"
                            error={errors.password}
                            required
                        />
                        <p id="password-help" className="-mt-2 text-sm text-ink-600">
                            Choose a password with at least {minimumPasswordLength} characters.
                        </p>
                        <PortalField
                            label="Confirm new password"
                            name="password_confirmation"
                            type="password"
                            autoComplete="new-password"
                            minLength={minimumPasswordLength}
                            error={errors.password_confirmation}
                            required
                        />
                        <SubmitButton processing={processing}>
                            {processing ? 'Activating account…' : 'Accept invitation'}
                        </SubmitButton>
                    </>
                )}
            </Form>
        </AccountTask>
    );
}
