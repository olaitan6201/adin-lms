import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';
import type { AcademicStatus, ApprovalActions } from './academicCoreTypes';

export function CurriculumDecisionForm({ status, actions }: {
    status: AcademicStatus;
    actions: ApprovalActions;
}) {
    const action = actions.review ?? actions.approve;
    const label = actions.review ? 'Record review' : 'Approve version';

    if (action === null) {
        return null;
    }

    return (
        <Form
            action={action}
            method="post"
            aria-label={label}
            options={{ preserveScroll: true }}
            className="space-y-3"
        >
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <input type="hidden" name="status" value={status} />
                    <p className="text-sm text-muted-foreground">
                        Your decision records your identity and the time against this exact version.
                    </p>
                    <Button type="submit" disabled={processing}>
                        {processing ? 'Saving…' : label}
                    </Button>
                    <p role="status">{recentlySuccessful ? 'Decision recorded.' : ''}</p>
                </FormFeedback>
            )}
        </Form>
    );
}
