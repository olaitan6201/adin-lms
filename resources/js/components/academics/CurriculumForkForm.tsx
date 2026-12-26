import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';

/**
 * Takes an approved version onward as the next draft, which is the only way an approved plan is revised.
 *
 * The approved version keeps its courses, outcomes, approval actor and time; the desk leaves them here and the
 * door answers with the new draft, so a mistaken press cannot rewrite a version an offering cites.
 */
export function CurriculumForkForm({ action, version }: {
    action: string;
    version: number;
}) {
    return (
        <Form
            action={action}
            method="post"
            aria-label="Fork this version"
            className="space-y-3"
        >
            {({ errors, processing }) => (
                <FormFeedback errors={errors}>
                    <p className="text-sm text-muted-foreground">
                        {`Version ${version} is approved and quoted by offerings, so it is never rewritten.`}
                        {' Forking copies its courses, outcomes and prerequisites into a new draft.'}
                    </p>
                    <Button
                        type="submit"
                        size="sm"
                        variant="outline"
                        disabled={processing}
                    >
                        {processing ? 'Forking…' : 'Fork to a new draft'}
                    </Button>
                </FormFeedback>
            )}
        </Form>
    );
}
