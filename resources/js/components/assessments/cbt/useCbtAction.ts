import { useState } from 'react';
import { CbtActionError, postCbtAction } from './postCbtAction';

type Runner = <T>(url: string, data: Record<string, string>) => Promise<T | null>;

type Action = {
    busy: boolean;
    /** The refusal to read out: a field message when the desk named one, otherwise the status. */
    error: string;
    /** The refusal per field, so a message can sit beside the control it belongs to. */
    fields: Record<string, string>;
    run: Runner;
};

/**
 * One desk action at a time: it reports the busy state, keeps the refusal on screen and hands the reply
 * back to the caller, which decides what the desk's answer changes on the form.
 */
export function useCbtAction(): Action {
    const [busy, setBusy] = useState(false);
    const [error, setError] = useState('');
    const [fields, setFields] = useState<Record<string, string>>({});

    async function run<T>(url: string, data: Record<string, string>): Promise<T | null> {
        setBusy(true);
        setError('');
        setFields({});

        try {
            return await postCbtAction<T>(url, data);
        } catch (failure) {
            setError(
                failure instanceof Error
                    ? failure.message
                    : 'The desk could not answer. Check the choice and try again.',
            );
            setFields(failure instanceof CbtActionError ? failure.fields : {});
            return null;
        } finally {
            setBusy(false);
        }
    }

    return { busy, error, fields, run };
}
