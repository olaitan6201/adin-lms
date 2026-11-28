import { VerifiedRecord } from '@/components/shared/records/VerifiedRecord';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';
import { PortalField } from '@/components/forms/PortalForm';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { RecordField } from '../academics/RecordField';
import { Form } from '@inertiajs/react';

export function RegisterLecturer({ departmentOptionsHref }: { departmentOptionsHref: string }) {
    return (
        <Form action="/staff" method="post" className="grid gap-3 rounded border p-4">
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <h2 className="text-xl font-semibold">Register a lecturer</h2>
                    <PortalField
                        label="Staff number"
                        name="staff_number"
                        maxLength={191}
                        required
                        error={errors.staff_number}
                        announceError={false}
                    />
                    <PortalField
                        label="Verified account email"
                        name="account_email"
                        type="email"
                        required
                        error={errors.account_email}
                        announceError={false}
                    />
                    <SearchableSelect
                        href={departmentOptionsHref}
                        name="department_id"
                        required
                        error={errors.department_id}
                        label="Department"
                        hint="Search by department name or code."
                    />
                    <VerifiedRecord error={errors.verified}>I verified this account against the staff record.</VerifiedRecord>
                    <Button disabled={processing}>
                        Register lecturer
                    </Button>
                    {recentlySuccessful && <p role="status">Lecturer registered.</p>}
                </FormFeedback>
            )}
        </Form>
    );
}

export function ChangeAllocation({
    offeringOptionsHref,
    staffOptionsHref,
}: {
    offeringOptionsHref: string;
    staffOptionsHref: string;
}) {
    return (
        <Form action="/staff/allocations" method="post" className="grid gap-3 rounded border p-4">
            {({ errors, processing, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    <h2 className="text-xl font-semibold">Teaching allocation</h2>
                    <SearchableSelect
                        href={staffOptionsHref}
                        name="staff_number"
                        required
                        error={errors.staff_number}
                        label="Lecturer"
                        hint="Search by name or staff number."
                    />
                    <SearchableSelect
                        href={offeringOptionsHref}
                        name="offering"
                        required
                        error={errors.offering}
                        label="Course offering"
                        hint="Search by course code or course title."
                    />
                    <RecordField field={{ name: 'operation', label: 'Action', initial: 'assign', options: [
                        { id: 'assign', name: 'Assign' }, { id: 'remove', name: 'Remove' },
                    ] }} error={errors.operation} />
                    <Button disabled={processing}>
                        Update allocation
                    </Button>
                    {recentlySuccessful && <p role="status">Allocation saved.</p>}
                </FormFeedback>
            )}
        </Form>
    );
}
