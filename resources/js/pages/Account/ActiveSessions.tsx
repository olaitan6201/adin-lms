import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { ConfirmDialog } from '@/components/ui/overlays/ConfirmDialog';
import { RecordPanel } from '@/components/shared/records/WorkspaceRecord';

export type ActiveSessionRow = {
    id: string;
    full_name: string;
    email: string;
    last_seen: string;
    expires_at: string;
};

function ActiveSession({ session, onRevoke }: {
    session: ActiveSessionRow;
    onRevoke: () => void;
}) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
                <strong>{session.full_name}</strong> · {session.email}
                <p className="font-mono text-xs text-ink-600">Session {session.id.slice(-8)}</p>
                <p className="mt-1 text-[13px] text-ink-600">
                    Last active {new Date(session.last_seen).toLocaleString()} · expires {new Date(session.expires_at).toLocaleString()}
                </p>
            </div>
            <Button
                type="button"
                variant="destructive"
                aria-label={`Revoke session ${session.id.slice(-8)} for ${session.full_name}`}
                onClick={onRevoke}
            >
                Revoke session
            </Button>
        </li>
    );
}

/** The live session register on the profile: check the account, then revoke its session. */
export function ActiveSessions({ sessions, previous, next }: {
    sessions: ActiveSessionRow[];
    previous: string | null;
    next: string | null;
}) {
    const [pending, setPending] = useState<ActiveSessionRow | null>(null);

    return (
        <RecordPanel
            title="Active sessions"
            description="Check the account and last active time before revoking a session. That device must then sign in again."
        >
            {!sessions.length && <p>No active sessions.</p>}
            <ol className="divide-y">
                {sessions.map((s) => (
                    <ActiveSession key={s.id} session={s} onRevoke={() => setPending(s)} />
                ))}
            </ol>
            <div className="flex gap-4">
                {previous && <Link href={previous}>Previous page</Link>}
                {next && <Link href={next}>Next page</Link>}
            </div>
            {pending && (
                <ConfirmDialog
                    title="Revoke session"
                    message={`${pending.full_name} (${pending.email}) must sign in again on that device.`}
                    confirmLabel="Revoke session"
                    onConfirm={() => {
                        setPending(null);
                        router.delete(`/security/sessions/${pending.id}`);
                    }}
                    close={() => setPending(null)}
                />
            )}
        </RecordPanel>
    );
}
