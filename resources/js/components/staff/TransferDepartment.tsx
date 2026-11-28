import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';

export function TransferDepartment({
    action,
    departmentOptionsHref,
}: {
    action: string;
    departmentOptionsHref: string;
}) {
    return (
        <Form action={action} method="patch" className="grid gap-3">
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <SearchableSelect
                        href={departmentOptionsHref}
                        name="department_id"
                        required
                        error={errors.department_id}
                        label="New department"
                        hint="Search by department name or code."
                    />
                    <Button className="justify-self-start" disabled={processing}>Save department</Button>
                    {recentlySuccessful && <p role="status">Department saved.</p>}
                </FormFeedback>
            )}
        </Form>
    );
}