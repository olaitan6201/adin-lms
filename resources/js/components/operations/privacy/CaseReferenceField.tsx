import type { ChangeEventHandler } from 'react';
import { OperationsInput } from '../OperationsFields';

type CaseReferenceProps = {
    label: string;
    error?: string;
    onChange?: ChangeEventHandler<HTMLInputElement>;
};

/**
 * The case reference an officer copies from the restricted case system. It is not an institutional
 * identifier and has no record here to search, so it stays typed and the server checks its shape.
 */
export function CaseReference(props: CaseReferenceProps) {
    return (
        <OperationsInput
            {...props}
            name="reference"
            maxLength={64}
            required
            pattern={'[A-Za-z0-9_\\-]{1,64}'}
        />
    );
}
