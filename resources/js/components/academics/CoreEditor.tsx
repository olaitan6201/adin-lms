import type { ReactNode } from 'react';
import RecordForm, { type Field } from './RecordForm';
import { Disclosure } from './Disclosure';

export function CoreEditor({ title, submit, action, fields, method, description }: {
    title: string;
    submit: string;
    action: string;
    fields?: Field[];
    method?: 'post' | 'patch';
    description?: ReactNode;
}) {
    return (
        <Disclosure label={title} className="min-w-0 border-t border-border">
            {description && <p className="mb-2 text-sm text-muted-foreground">{description}</p>}
            <RecordForm
                title={submit}
                action={action}
                fields={fields}
                method={method}
                resetOnSuccess={method !== 'patch'}
                preserveScroll
            />
        </Disclosure>
    );
}
