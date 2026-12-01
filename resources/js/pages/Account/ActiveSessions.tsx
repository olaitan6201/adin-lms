import { Button } from '@/components/ui/button';
import { Form, Link } from '@inertiajs/react';
import { RecordPanel } from '@/components/shared/records/WorkspaceRecord';

export type ActiveSessionRow = {
    id: string;
    full_name: string;
    email: string;
    last_seen: string;
    expires_at: string;
};

function ActiveSession({ session }: { session: ActiveSessionRow }) {
    return (
        <li className="flex flex-wrap items-center justify-between gap-3 py-3">
            <div>
                <strong>{session.full_name}</strong> · {session.email}
                <p className="font-mono text-xs text-ink-600">Session {session.id.slice(-8)}</p>
                <p className="mt-1 text-[13px] text-ink-600">
                    Last active {new Date(session.last_seen).toLocaleString()} · expires {new Date(session.expires_at).toLocaleString()}
                </p>
            </div>
            <Form method="delete" action={`/security/sessions/${session.id}`}>
                {({ processing }) => (
                    <Button
                        variant="destructive"
                        disabled={processing}
                        aria-label={`Revoke session ${session.id.slice(-8)} for ${session.full_name}`}
                    >
                        Revoke session
                    </Button>
                )}
            </Form>
        </li>
    );
}

/** The live session register on the profile: check the account, then revoke its session. */
export function ActiveSessions({ sessions, previous, next }: {
    sessions: ActiveSessionRow[];
    previous: string | null;
    next: string | null;
}) {
    return (
        <RecordPanel
            title="Active sessions"
            description="Check the account and last active time before revoking a session. That device must then sign in again."
        >
            {!sessions.length && <p>No active sessions.</p>}
            <ol className="divide-y">
                {sessions.map((s) => (
                    <ActiveSession key={s.id} session={s} />
                ))}
            </ol>
            <div className="flex gap-4">
                {previous && <Link href={previous}>Previous page</Link>}
                {next && <Link href={next}>Next page</Link>}
            </div>
        </RecordPanel>
    );
}
