import { useState, type ChangeEvent } from 'react';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';
import { CaseReference } from './CaseReferenceField';
import { chosenReference, referenceTarget, type OperationFields, type PrivacyOperation } from './privacyOperation';
import { ApprovalReceipt, SubjectAccount } from './ReferencePickers';

function ExecutionFields({ errors, routes }: OperationFields) {
    const [subject, setSubject] = useState('');
    const [caseReference, setCaseReference] = useState('');
    const [confirmed, setConfirmed] = useState(false);

    function clearConfirmation() {
        setConfirmed(false);
    }

    function chooseSubject(option: ReferenceOption | null) {
        setSubject(option?.value ?? '');
        clearConfirmation();
    }

    function changeReference(event: ChangeEvent<HTMLInputElement>) {
        setCaseReference(event.target.value);
        clearConfirmation();
    }

    return (
        <>
            <SubjectAccount
                routes={routes}
                name="subject"
                error={errors.subject}
                onSelect={chooseSubject}
            />
            {subject !== '' && (
                <ApprovalReceipt
                    routes={routes}
                    subject={subject}
                    error={errors.approval}
                    onSelect={clearConfirmation}
                />
            )}
            <CaseReference
                label="Case reference on the approval receipt"
                error={errors.reference}
                onChange={changeReference}
            />
            <Label className="flex items-baseline gap-2 break-all">
                <Checkbox
                    name="confirmed"
                    value="yes"
                    required
                    checked={confirmed}
                    onCheckedChange={(value) => setConfirmed(value === true)}
                />
                I checked the subject, approval and scope against {caseReference || 'the case'} in the
                restricted system.
            </Label>
        </>
    );
}

export const executeApproval: PrivacyOperation = {
    heading: 'Execute an approval',
    description:
        'Choose the subject and the receipt recorded by the approving officer. A different authorised officer must act within 24 hours. Execution releases the approved extract or permanently deletes eligible withdrawn consents.',
    action: 'Execute recorded action',
    variant: 'destructive',
    Fields: ExecutionFields,
    target: (fields, routes) => {
        if (fields.get('confirmed') !== 'yes') {
            return null;
        }

        fields.delete('confirmed');
        const subject = chosenReference(fields, 'subject');
        const approval = chosenReference(fields, 'approval');
        if (subject === '' || approval === '') {
            return null;
        }

        return referenceTarget(routes.execute, { subject, approval });
    },
    receipt: (data) => ({
        message: 'Approved action completed.',
        details: JSON.stringify(data, null, 2),
    }),
    notFound: { approval: 'Choose the subject and receipt recorded on the same approval.' },
};
