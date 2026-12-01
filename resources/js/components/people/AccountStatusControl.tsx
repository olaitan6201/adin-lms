import { Form } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import type { AccountSummary, PeoplePermissions } from './types';

type Props = {
    account: AccountSummary;
    permissions: PeoplePermissions;
    self: boolean;
};

/**
 * The drawer's status action, rendered directly at the top of the panel next to the
 * identity badges. Suspended accounts reactivate; active ones suspend.
 */
export function AccountStatusControl({ account, permissions, self }: Props) {
    if (!permissions.change_status || self) {
        return null;
    }

    if (account.privileged && !permissions.inspect_roles) {
        return <p className="text-sm text-ink-600">Administrator account. Status changes need grant authority.</p>;
    }

    const suspend = account.status === 'active';
    const nextStatus = suspend ? 'suspended' : 'active';
    const action = suspend ? 'Suspend' : 'Reactivate';

    return (
        <Form action={account.status_href} method="patch">
            {({ errors, processing }) => (
                <div className="space-y-2">
                    <input type="hidden" name="status" value={nextStatus} />
                    <Button
                        data-status-trigger={account.id}
                        className="h-auto min-h-9 max-w-full whitespace-normal text-start"
                        disabled={processing}
                    >
                        {action} {account.full_name}
                    </Button>
                    {processing && <p role="status">Saving status…</p>}
                    {errors.status && <p role="alert" className="text-sm text-rose-700">{errors.status}</p>}
                </div>
            )}
        </Form>
    );
}
