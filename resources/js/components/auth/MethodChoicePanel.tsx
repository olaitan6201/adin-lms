import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';

type MethodOption = {
    value: 'authenticator' | 'email';
    title: string;
    description: string;
    buttonLabel: string;
};

const methodOptions: MethodOption[] = [
    {
        value: 'authenticator',
        title: 'Authenticator app',
        description: 'Use a six-digit code from an authenticator app on your phone each time you sign in.',
        buttonLabel: 'Choose authenticator app',
    },
    {
        value: 'email',
        title: 'Email code',
        description: 'Receive a six-digit code at your account email address each time you sign in.',
        buttonLabel: 'Choose email code',
    },
];

export function MethodChoicePanel() {
    return (
        <section
            className="grid gap-3"
            aria-labelledby="method-choice-heading"
            aria-describedby="method-choice-note"
        >
            <div className="grid gap-1">
                <h2 id="method-choice-heading" className="text-sm font-semibold text-ink-900">
                    Choose your sign-in method
                </h2>
                <p id="method-choice-note" className="text-sm leading-relaxed text-ink-600">
                    Pick the method you will use each time you sign in. Your choice becomes permanent after you
                    verify your first code and cannot be changed later from your profile. Both methods provide
                    single-use backup codes for recovery.
                </p>
            </div>
            <ul className="grid gap-3">
                {methodOptions.map((option) => (
                    <li key={option.value}>
                        <article
                            className="grid gap-2 rounded-lg border border-ink-200 bg-ink-100 p-4"
                            aria-labelledby={`${option.value}-choice-heading`}
                        >
                            <h3
                                id={`${option.value}-choice-heading`}
                                className="text-sm font-semibold text-ink-900"
                            >
                                {option.title}
                            </h3>
                            <p className="text-sm leading-relaxed text-ink-600">{option.description}</p>
                            <Form action="/security/challenge/method" method="post" className="grid gap-2">
                                {({ processing }) => (
                                    <>
                                        <input type="hidden" name="method" value={option.value} />
                                        <Button
                                            type="submit"
                                            className="w-full"
                                            disabled={processing}
                                        >
                                            {processing ? 'Saving…' : option.buttonLabel}
                                        </Button>
                                    </>
                                )}
                            </Form>
                        </article>
                    </li>
                ))}
            </ul>
        </section>
    );
}
