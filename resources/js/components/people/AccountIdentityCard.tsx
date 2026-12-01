import { Form } from '@inertiajs/react';
import { useState, type ReactNode } from 'react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { referenceKind, type ReferenceKind } from '@/components/forms/referenceOptions';
import { roleLabel } from './labels';
import type { AccessDetails, AccountSummary } from './types';

const idleOptions = [15, 30, 60, 120];

const referenceCopy: Record<ReferenceKind, { label: string; hint: string }> = {
    faculty: { label: 'Faculty', hint: 'Search by faculty name or code.' },
    department: { label: 'Department', hint: 'Search by department name or code.' },
    offering: {
        label: 'Course offering',
        hint: 'Search by course code or course title.',
    },
};

function Field({ label, children }: {
    label: string;
    children: ReactNode;
}) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            {children}
        </label>
    );
}

function ReadonlyIdentity({ account, idleMinutes }: {
    account: AccountSummary;
    idleMinutes: number;
}) {
    const role = account.roles?.[0]?.code;

    return (
        <div className="grid grid-cols-2 gap-3">
            <Field label="Staff ID">
                <input className="input" value={account.staff_id ?? 'Not recorded'} readOnly />
            </Field>
            <Field label="Email">
                <input className="input" value={account.email} readOnly />
            </Field>
            <Field label="Role">
                <input className="input" value={role ? roleLabel(role) : 'Not recorded'} readOnly />
            </Field>
            <Field label="Idle logout">
                <input className="input" value={`${account.idle_minutes ?? idleMinutes} minutes`} readOnly />
            </Field>
        </div>
    );
}

/**
 * The identity card of the person drawer. Grant holders edit it and save through the
 * drawer footer; everyone else reads the same fields. The role assignment replaces the
 * account's first grant, so a scoped role asks for its scope reference on the spot.
 */
export function AccountIdentityCard({ account, details, idleMinutes }: {
    account: AccountSummary;
    details: AccessDetails | null;
    idleMinutes: number;
}) {
    const [role, selectRole] = useState(details?.grants[0]?.role ?? '');

    if (!details || !details.editable) {
        return <ReadonlyIdentity account={account} idleMinutes={idleMinutes} />;
    }

    const scope = details.roles.find((option) => option.code === role)?.scope;
    const kind = referenceKind(scope);
    const reference = kind ? referenceCopy[kind] : undefined;
    const referenceHref = kind && details.reference_hrefs ? details.reference_hrefs[kind] : null;
    const idleValue = details.account.idle_minutes ?? idleMinutes;
    const unchangedRole = role === (details.grants[0]?.role ?? '');

    return (
        <Form
            id="account-record"
            action={details.record_href}
            method="put"
            className="grid grid-cols-2 gap-3"
        >
            {({ errors }) => (
                <FormFeedback errors={errors}>
                    <Field label="Staff ID">
                        <input className="input" value={account.staff_id ?? 'Not recorded'} readOnly />
                    </Field>
                    <Field label="Email">
                        <input className="input" name="email" defaultValue={details.account.email} />
                    </Field>
                    <Field label="Role">
                        <select
                            className="select"
                            name="role"
                            value={role}
                            onChange={(event) => selectRole(event.target.value)}
                        >
                            <option value="">No role assigned</option>
                            {details.roles.map((option) => (
                                <option key={option.code} value={option.code}>
                                    {roleLabel(option.code)}
                                </option>
                            ))}
                        </select>
                    </Field>
                    <Field label="Idle logout">
                        <select className="select" name="idle_minutes" defaultValue={idleValue}>
                            {idleOptions.map((minutes) => (
                                <option key={minutes} value={minutes}>
                                    {minutes} minutes
                                </option>
                            ))}
                        </select>
                    </Field>
                    {reference && referenceHref && (
                        <SearchableSelect
                            key={referenceHref}
                            href={referenceHref}
                            name="reference"
                            required={!unchangedRole}
                            error={errors.reference}
                            label={reference.label}
                            hint={reference.hint}
                        />
                    )}
                </FormFeedback>
            )}
        </Form>
    );
}
