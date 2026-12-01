import { useId } from 'react';
import { X } from 'lucide-react';
import { Button } from '@/components/ui/button';
import { MountedDialog } from '@/components/ui/overlays/MountedDialog';
import { Badge } from '@/components/ui/data-display/Badge';
import { permissionLabel, roleLabel, scopeLabel } from './labels';
import type { AccessGrant } from './types';

/**
 * The read-only detail for one account's assigned permissions: every grant with its
 * scope and the full permission set it carries. No actions are offered in this modal;
 * role changes happen through the identity card.
 */
export function AccountPermissionsModal({ grants, close }: {
    grants: AccessGrant[];
    close: () => void;
}) {
    const heading = useId();

    return (
        <MountedDialog
            labelledBy={heading}
            close={close}
            wrapTabFocus
            className="m-auto flex max-h-[85dvh] w-full max-w-lg flex-col bg-white p-0 text-sm shadow-xl backdrop:bg-ink-900/45"
        >
            <header className="flex shrink-0 items-start justify-between gap-3 border-b border-ink-100 px-5 py-4">
                <div>
                    <h2 id={heading} className="text-[15px] font-semibold text-ink-900">
                        Assigned permissions
                    </h2>
                    <p className="mt-0.5 text-[13px] text-ink-500">
                        Everything this account can see and change through its roles
                    </p>
                </div>
                <button
                    type="button"
                    className="btn btn-ghost btn-sm shrink-0"
                    aria-label="Close panel"
                    onClick={close}
                >
                    <X size={18} aria-hidden="true" />
                </button>
            </header>
            <div className="flex-1 space-y-4 overflow-y-auto p-5">
                {!grants.length && <p>No roles are assigned to this account.</p>}
                {grants.map((grant) => (
                    <section key={grant.id} className="space-y-2">
                        <div className="flex items-center justify-between gap-3">
                            <h3 className="text-[13px] font-semibold text-ink-800">{roleLabel(grant.role)}</h3>
                            <Badge tone="slate">{scopeLabel(grant.scope)}</Badge>
                        </div>
                        <ul className="divide-y divide-ink-100 rounded-lg border border-ink-100">
                            {grant.permissions.map((code) => (
                                <li
                                    key={code}
                                    className="flex items-center justify-between gap-3 px-3 py-2 text-[13px]"
                                >
                                    <span className="text-ink-600">{permissionLabel(code)}</span>
                                    <span className="font-mono text-[11px] text-ink-400">{code}</span>
                                </li>
                            ))}
                        </ul>
                    </section>
                ))}
            </div>
            <footer className="flex shrink-0 justify-end gap-2 border-t border-ink-100 p-4">
                <Button type="button" variant="outline" onClick={close}>
                    Close
                </Button>
            </footer>
        </MountedDialog>
    );
}
