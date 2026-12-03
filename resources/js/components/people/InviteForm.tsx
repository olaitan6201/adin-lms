import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { referenceKind, type ReferenceKind } from '@/components/forms/referenceOptions';
import { roleLabel } from './labels';

const inviteRoles = [
    'institutional_admin',
    'ict_admin',
    'dean',
    'head_of_department',
    'lecturer',
    'examination_officer',
    'quality_assurance_officer',
    'guardian',
    'registrar',
];

const referenceCopy: Record<ReferenceKind, { label: string; hint: string }> = {
    faculty: { label: 'Faculty', hint: 'Search by faculty name or code.' },
    department: { label: 'Department', hint: 'Search by department name or code.' },
    offering: {
        label: 'Course offering',
        hint: 'Search by course code or course title.',
    },
};

function roleScope(code: string): string | null {
    if (code === 'dean') {
        return 'faculty';
    }
    if (code === 'head_of_department') {
        return 'department';
    }
    if (code === 'lecturer') {
        return 'offering';
    }

    return null;
}

/** The accounts.invite form: a staff role that is never a student, with the scope reference for scoped roles. */
export function InviteForm({ action, referenceHrefs, onInvited }: {
    action: string;
    referenceHrefs: Record<string, string>;
    onInvited: () => void;
}) {
    const [role, selectRole] = useState('');
    const kind = referenceKind(roleScope(role) ?? undefined);
    const reference = kind ? referenceCopy[kind] : undefined;
    const referenceHref = kind ? referenceHrefs[kind] : null;

    return (
        <Form
            action={action}
            method="post"
            className="grid gap-3"
            resetOnSuccess
            onSuccess={onInvited}
        >
            {({ errors, processing }) => (
                <FormFeedback errors={errors}>
                    <PortalField
                        label="Full name"
                        name="full_name"
                        autoComplete="name"
                        maxLength={191}
                        error={errors.full_name}
                        required
                    />
                    <PortalField
                        label="Institutional email"
                        type="email"
                        name="email"
                        autoComplete="email"
                        inputMode="email"
                        maxLength={191}
                        error={errors.email}
                        required
                    />
                    <label className="block">
                        <span className="label">
                            Invite as
                            <span aria-hidden="true" className="required-mark">*</span>
                        </span>
                        <select
                            className="select"
                            name="role"
                            value={role}
                            onChange={(event) => selectRole(event.target.value)}
                            required
                        >
                            <option value="">Select a role</option>
                            {inviteRoles.map((code) => (
                                <option key={code} value={code}>
                                    {roleLabel(code)}
                                </option>
                            ))}
                        </select>
                        {errors.role && (
                            <p className="auth-error" role="alert">
                                {errors.role}
                            </p>
                        )}
                    </label>
                    {reference && referenceHref && (
                        <SearchableSelect
                            key={referenceHref}
                            href={referenceHref}
                            name="reference"
                            required
                            error={errors.reference}
                            label={reference.label}
                            hint={reference.hint}
                        />
                    )}
                    <p className="text-sm text-ink-600">
                        The recipient accepts by email link and sets their own password.
                    </p>
                    <SubmitButton processing={processing}>
                        {processing ? 'Sending invitation…' : 'Send invitation'}
                    </SubmitButton>
                </FormFeedback>
            )}
        </Form>
    );
}
