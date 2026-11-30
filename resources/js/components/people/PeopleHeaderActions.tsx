import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { ProvisionForm } from './ProvisionAccount';

/**
 * The desk header actions. Both are server-backed: the session monitor is the existing
 * security surface, and Add person posts to accounts.store through the same form the
 * account register panel uses.
 */
export function PeopleHeaderActions({ provisionHref, sessionsHref, canProvision }: {
    provisionHref: string;
    sessionsHref: string | null;
    canProvision: boolean;
}) {
    const [adding, setAdding] = useState(false);

    function close() {
        setAdding(false);
    }

    return (
        <>
            {sessionsHref && (
                <Action icon="lock" href={sessionsHref}>
                    Session monitor
                </Action>
            )}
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
