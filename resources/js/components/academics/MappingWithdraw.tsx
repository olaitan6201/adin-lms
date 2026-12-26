import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';

/** Takes a recorded course-to-programme link back off the coverage map. */
export function MappingWithdraw({ action, label }: {
    action: string;
    label: string;
}) {
    return (
        <Form action={action} method="delete" options={{ preserveScroll: true }}>
            {({ errors, processing }) => (
                <FormFeedback errors={errors}>
                    <Button
                        type="submit"
                        size="xs"
                        variant="ghost"
                        disabled={processing}
                        aria-label={label}
                    >
                        {processing ? 'Withdrawing…' : 'Withdraw'}
                    </Button>
                </FormFeedback>
            )}
        </Form>
    );
}
