import { useState } from 'react';
import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Field, FieldError, FieldLabel } from '@/components/ui/field';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { referenceKind, type ReferenceKind } from '@/components/forms/referenceOptions';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { roleLabel } from './labels';

type Props = {
    path: string;
    referenceHrefs: Record<ReferenceKind, string> | null;
    roles: {
        code: string;
        scope: string;
    }[];
};

const referenceCopy: Record<ReferenceKind, { label: string; hint: string }> = {
    faculty: { label: 'Faculty', hint: 'Search by faculty name or code.' },
    department: { label: 'Department', hint: 'Search by department name or code.' },
    offering: {
        label: 'Course offering',
        hint: 'Search by course code or course title.',
    },
};

export function GrantAccess({ path, referenceHrefs, roles }: Props) {
    const [role, selectRole] = useState('');
    const scope = roles.find((option) => option.code === role)?.scope;
    const kind = referenceKind(scope);
    const reference = kind ? referenceCopy[kind] : undefined;
    const referenceHref = kind && referenceHrefs ? referenceHrefs[kind] : null;

    return (
        <RegistryPanel title="Grant access">
            <Form action={path} method="post" className="grid gap-3">
                {({ errors, processing }) => (
                    <FormFeedback errors={errors}>
                        <Field data-invalid={errors.role ? true : undefined}>
                            <FieldLabel htmlFor="assign-role">Assign role</FieldLabel>
                            <NativeSelect
                                id="assign-role"
                                name="role"
                                required
                                value={role}
                                aria-invalid={errors.role ? true : undefined}
                                aria-describedby={errors.role ? 'assign-role-error' : undefined}
                                onChange={(event) => selectRole(event.target.value)}
                            >
                                <NativeSelectOption value="">Choose a role</NativeSelectOption>
                                {roles.map((option) => (
                                    <NativeSelectOption key={option.code} value={option.code}>
                                        {roleLabel(option.code)}
                                    </NativeSelectOption>
                                ))}
                            </NativeSelect>
                            <FieldError id="assign-role-error" role={undefined}>
                                {errors.role}
                            </FieldError>
                        </Field>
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
                        {scope === 'institution' && <p>This grant applies institution-wide.</p>}
                        <Button className="justify-self-start" disabled={processing}>
                            Grant role
                        </Button>
                    </FormFeedback>
                )}
            </Form>
        </RegistryPanel>
    );
}