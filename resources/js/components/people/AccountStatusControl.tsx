import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { Collapsible, CollapsibleContent, CollapsibleTrigger } from '@/components/ui/collapsible';
import type { AccountSummary, PeoplePermissions } from './types';

type Props = {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
};

export function AccountStatusControl({ account, permissions, self }: Props) {
    if (!permissions.change_status) {
        return null;
    }

    if (self) {
        return null;
    }

    if (account.privileged && !permissions.inspect_roles) {
        return <p className="text-sm text-ink-600">Administrator account. Status changes need grant authority.</p>;
    }

    const suspend = account.status === 'active';
    const nextStatus = suspend ? 'suspended' : 'active';
    const action = suspend ? 'Suspend' : 'Reactivate';

    return (
        <Collapsible>
            <CollapsibleTrigger asChild>
                <Button
                    type="button"
                    data-status-trigger={account.id}
                    variant="outline"
                    className="h-auto min-h-9 max-w-full whitespace-normal text-start"
                >
                    Change status
                </Button>
            </CollapsibleTrigger>
            <CollapsibleContent forceMount className="space-y-3 pt-3 data-[state=closed]:hidden">
                <Form action={account.status_href} method="patch">
                    {({ errors, processing }) => (
                        <div className="space-y-2">
                            <input type="hidden" name="status" value={nextStatus} />
                            <Button
                                className="h-auto min-h-11 max-w-full whitespace-normal break-words"
                                disabled={processing}
                            >
                                {action} {account.full_name}
                            </Button>
                            {processing && <p role="status">Saving status…</p>}
                            {errors.status && <p role="alert" className="text-sm text-rose-700">{errors.status}</p>}
                        </div>
                    )}
                </Form>
            </CollapsibleContent>
        </Collapsible>
    );
}