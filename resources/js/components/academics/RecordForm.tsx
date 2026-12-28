import { FormFeedback } from '@/components/forms/FormFeedback';
import { RecordField } from './RecordField';
import { Form } from '@inertiajs/react';

export type Choice = {
    id: string;
    name: string;
};

export type Field = {
    name: string;
    label: string;
    options?: Choice[];
    /** Server-backed lookup endpoint: the value is chosen from results, never typed. */
    lookup?: string;
    type?: string;
    initial?: string;
    initialLabel?: string;
    optional?: boolean;
    disabled?: boolean;
    multiple?: boolean;
    min?: number;
    max?: number;
    maxLength?: number;
    autoComplete?: string;
    inputMode?: 'decimal' | 'numeric' | 'email';
    showSelectedOption?: boolean;
    description?: string;
};

export default function RecordForm({
    title,
    action,
    fields = [],
    method = 'post',
    resetOnSuccess = false,
    preserveScroll = false,
    onStart,
    onSuccess,
    submitId,
}: {
    title: string;
    action: string;
    fields?: Field[];
    method?: 'post' | 'delete' | 'patch';
    resetOnSuccess?: boolean;
    preserveScroll?: boolean;
    onStart?: () => void;
    onSuccess?: () => void;
    submitId?: string;
}) {
    return (
        <Form
            action={action}
            method={method}
            className="my-4 grid gap-4 border-l-2 border-border pl-4"
            options={{ preserveScroll }}
            resetOnSuccess={resetOnSuccess}
            onStart={onStart}
            onSuccess={onSuccess}
        >
            {({ processing, errors, recentlySuccessful }) => (
                <FormFeedback errors={errors}>
                    {fields.map((f) => (
                        <RecordField key={f.name} field={f} error={errors[f.name]} />
                    ))}
                    <button
                        id={submitId}
                        type="submit"
                        className={`btn ${method === 'delete' ? 'btn-danger' : 'btn-primary'}`}
                        disabled={processing}
                    >
                        {title}
                    </button>
                    {processing && <p role="status">Saving…</p>}
                    {!onSuccess && recentlySuccessful && <p role="status">Saved.</p>}
                </FormFeedback>
            )}
        </Form>
    );
}

export const field = (name: string, label: string, options?: Choice[]): Field => ({
    name,
    label,
    options,
});
