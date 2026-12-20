import { Button } from '@/components/ui/button';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Form } from '@inertiajs/react';
import type { ComponentProps, ReactNode } from 'react';

interface PostProps {
    url: string;
    button: string;
    children?: ReactNode;
    /** The weight of the commit control. A way out of a booking is not the action the desk prefers. */
    variant?: ComponentProps<typeof Button>['variant'];
    /** Runs when the server accepts the post, so the desk can fold the form away. An error leaves it open. */
    onSuccess?: () => void;
}

export function Post({ url, button, children, variant = 'default', onSuccess }: PostProps) {
    return (
        <Form
            action={url}
            method="post"
            onSuccess={onSuccess}
            className="grid min-w-0 gap-4 py-2 [&_button:not([role])]:h-auto [&_button:not([role])]:min-h-9 [&_button:not([role])]:max-w-full [&_button:not([role])]:w-fit [&_button:not([role])]:whitespace-normal"
        >
            {({ processing, errors, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    {children}
                    <Button type="submit" variant={variant} disabled={processing}>
                        {processing ? 'Saving…' : button}
                    </Button>
                    <p aria-live="polite">{recentlySuccessful ? 'Saved.' : ''}</p>
                </FormFeedback>
            )}
        </Form>
    );
}
