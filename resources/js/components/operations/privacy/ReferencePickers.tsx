import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { referenceTarget, type PrivacyRoutes } from './privacyOperation';

type SubjectProps = {
    routes: PrivacyRoutes;
    name: string;
    label?: string;
    error?: string;
    required?: boolean;
    onSelect?: (option: ReferenceOption | null) => void;
};

/** Accounts the desk may act on. The server owns the scope and excludes the signed-in officer. */
export function SubjectAccount({ routes, name, label = 'Affected account', error, required = true, onSelect }: SubjectProps) {
    return (
        <SearchableSelect
            href={routes.subjectOptions}
            name={name}
            label={label}
            hint="Search by name or email address."
            required={required}
            error={error}
            onSelect={onSelect}
        />
    );
}

type ApprovalProps = {
    routes: PrivacyRoutes;
    subject: string;
    error?: string;
    onSelect?: (option: ReferenceOption | null) => void;
};

/**
 * Approval receipts for one subject. The subject position comes from the account picker, so the
 * list offered here is the same list the execute endpoint revalidates against.
 */
export function ApprovalReceipt({ routes, subject, error, onSelect }: ApprovalProps) {
    return (
        <SearchableSelect
            key={subject}
            href={referenceTarget(routes.approvalOptions, { subject })}
            name="approval"
            label="Approval receipt"
            hint="Receipts another officer recorded in the last 24 hours that have not been executed."
            required
            error={error}
            onSelect={onSelect}
        />
    );
}
