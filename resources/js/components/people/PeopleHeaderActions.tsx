import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { ProvisionForm } from './ProvisionAccount';

/** The desk header action. Add person posts to accounts.store through the same form the
 * account register panel uses; session revocation lives on the profile register. */
export function PeopleHeaderActions({ provisionHref, canProvision }: {
    provisionHref: string;
    canProvision: boolean;
}) {
    const [adding, setAdding] = useState(false);

    function close() {
        setAdding(false);
    }

    return (
        <>
            {canProvision && (
                <Action icon="userPlus" variant="primary" onClick={() => setAdding(true)}>
                    Add person
                </Action>
            )}
            {adding && (
                <Drawer
                    title="Add person"
                    subtitle="Creates the account and sends its password link."
                    close={close}
                >
                    <ProvisionForm action={provisionHref} onProvisioned={close} />
                </Drawer>
            )}
        </>
    );
}
