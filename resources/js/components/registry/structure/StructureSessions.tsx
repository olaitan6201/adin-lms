import { useState } from 'react';
import { Records } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { SessionSettingsDrawer } from './SessionSettingsDrawer';
import { semesterHeading, sessionState, today, windowLabel } from './structureCalendar';
import type { SessionState } from './structureCalendar';
import type { Selection, Session, StructureProps } from './liveRecords';

type SessionRecords = Pick<StructureProps, 'sessions' | 'semesters' | 'actions'>;

const stateTones: Record<SessionState, string> = {
    Active: 'emerald',
    Planned: 'sky',
    Archived: 'slate',
};

export function StructureSessions({ records, edit, saved }: {
    records: SessionRecords;
    edit: (selection: Selection) => void;
    saved: () => void;
}) {
    const [managed, setManaged] = useState<Session | null>(null);
    const currentDay = today();
    const windows = (session: Session) => records.semesters.filter(semester => semester.session_id === session.id);

    return (
        <>
            <Records
                title="Academic sessions and semesters"
                subtitle="Session windows set the current intake the desks count; semester windows are what offerings are timed to"
                columns={['Session', 'State', 'Window', 'Semesters', '']}
                keyboardScroll
                rowKeys={records.sessions.map(session => session.id)}
                actions={<Action icon="plus" onClick={() => edit({ kind: 'sessions' })}>Add session</Action>}
                rows={records.sessions.map(session => {
                    const state = sessionState(session.starts_on, session.ends_on, currentDay);

                    return [
                        <span className="font-medium text-ink-800" key="label">{session.label}</span>,
                        <Badge key="state" tone={stateTones[state]}>{state}</Badge>,
                        <span className="text-[13px] text-ink-500" key="window">
                            {windowLabel(session.starts_on, session.ends_on)}
                        </span>,
                        <span className="text-[13px] text-ink-500" key="semesters">
                            {semesterHeading(windows(session).map(semester => semester.position))}
                        </span>,
                        <Action
                            key="manage"
                            size="sm"
                            aria-label={`Manage ${session.label}`}
                            onClick={() => setManaged(session)}
                        >
                            Manage
                        </Action>,
                    ];
                })}
            />
            {managed && (
                <SessionSettingsDrawer
                    session={managed}
                    semesters={windows(managed)}
                    action={records.actions.sessions}
                    close={() => setManaged(null)}
                    saved={() => {
                        setManaged(null);
                        saved();
                    }}
                />
            )}
        </>
    );
}
