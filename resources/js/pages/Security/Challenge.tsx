import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import { Button } from '@/components/ui/button';
import { Form, Head, Link } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { AccountTask } from '@/components/auth/AccountTask';

export default function Challenge() {
    return (
        <AccountTask
            context="Account security"
            title="Verify your sign-in"
            introduction="Open your authenticator app to finish signing in."
        >
            <Head title="Verify your sign-in" />
            <Form
                action="/security/challenge"
                method="post"
                resetOnError={['code']}
                className="grid gap-4"
            >
                {({ errors, processing }) => (
                    <>
                        <PortalField
                            label="Authenticator code"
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
                            Enter the current six-digit code, including any leading zero.
                        </p>
                        <SubmitButton processing={processing}>Verify code</SubmitButton>
                    </>
                )}
            </Form>
            <div className="auth-help">
                <Collapsible>
                    <CollapsibleTrigger asChild>
                        <Button
                            type="button"
                            variant="link"
                            className="auth-link h-auto justify-self-start whitespace-normal p-0 text-start"
                        >
                            Need help with your authenticator?
                        </Button>
                    </CollapsibleTrigger>
                    <CollapsibleContent forceMount className="space-y-3 pt-3 data-[state=closed]:hidden">
                        <p>
                            For first-time setup, ask ICT for a setup key and add it to your app. If you no longer have
                            access to your authenticator, contact ICT.
                        </p>
                    </CollapsibleContent>
                </Collapsible>
            </div>
            <Button asChild variant="outline" className="w-full">
                <Link href="/logout" method="post" as="button">
                    Sign out
                </Link>
            </Button>
        </AccountTask>
    );
}
