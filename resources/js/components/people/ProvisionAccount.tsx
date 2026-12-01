import RecordForm, { field, type Field } from '@/components/academics/RecordForm';

const provisionFields: Field[] = [
    { ...field('full_name', 'Full name'), autoComplete: 'name', maxLength: 191 },
    {
        ...field('email', 'Institutional email'),
        type: 'email',
        autoComplete: 'email',
        inputMode: 'email',
        maxLength: 191,
    },
];

/** The accounts.store form, shared by the desk header and the register panel. */
export function ProvisionForm({ action, onProvisioned }: {
    action: string;
    onProvisioned?: () => void;
}) {
    return (
        <div className="space-y-3">
            <p>The account holder sets their password using the link sent by email.</p>
            <RecordForm
                action={action}
                title="Provision account"
                fields={provisionFields}
                onSuccess={onProvisioned}
            />
        </div>
    );
}
