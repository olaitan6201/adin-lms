import { NativeSelectOption } from '@/components/ui/native-select';
import { OperationsSelect } from '../OperationsFields';
import { CaseReference } from './CaseReferenceField';
import { chosenReference, referenceTarget, type PrivacyOperation } from './privacyOperation';
import { SubjectAccount } from './ReferencePickers';

export const approveCase: PrivacyOperation = {
    heading: 'Approve a case action',
    description: 'Verify the case, subject and scope. This records a receipt; it does not run the action.',
    action: 'Create approval receipt',
    variant: 'outline',
    Fields: ({ errors, operations, routes }) => (
        <>
            <SubjectAccount
                routes={routes}
                name="subject"
                error={errors.subject}
            />
            <CaseReference
                label="Case reference"
                error={errors.reference}
            />
            <OperationsSelect
                name="operation"
                label="Approved scope"
                error={errors.operation}
            >
                {operations.map((item) => (
                    <NativeSelectOption
                        key={item.value}
                        value={item.value}
                    >
                        {item.label}
                    </NativeSelectOption>
                ))}
            </OperationsSelect>
        </>
    ),
    target: (fields, routes) => {
        const subject = chosenReference(fields, 'subject');
        if (subject === '') {
            return null;
        }

        return referenceTarget(routes.approvals, { subject });
    },
    receipt: (_data, fields) => ({
        message: `Approval recorded for ${fields.get('reference')}. Another officer executes it from “Execute an approval”.`,
    }),
    notFound: { subject: 'Choose the affected account from the search results.' },
};
