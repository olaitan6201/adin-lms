import { useRef } from 'react';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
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

export function ProvisionAccount({ action }: { action: string }) {
    const trigger = useRef<HTMLButtonElement>(null);
    const panel = useRef<HTMLDivElement>(null);

    function handleOpenChange(open: boolean) {
        if (!open) {
            trigger.current?.focus();

            return;
        }

        requestAnimationFrame(() => panel.current?.querySelector<HTMLInputElement>('input')?.focus());
    }

    return (
        <Collapsible onOpenChange={handleOpenChange}>
            <CollapsibleTrigger asChild>
                <Button
                    ref={trigger}
                    type="button"
                    variant="outline"
                    className="h-auto min-h-9 max-w-full whitespace-normal text-start"
                >
                    Invite user
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent forceMount className="data-[state=closed]:hidden">
                <div ref={panel} className="pt-3">
                    <ProvisionForm action={action} />
                </div>
            </CollapsibleContent>
        </Collapsible>
    );
}
