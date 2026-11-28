import { Action } from '@/components/ui/controls/Action';
import { type Desk, exportRecords } from './Desk';
import { cap, Details, Records, status } from './Records';

type Event = {
    title: string;
    detail: string;
    level: string;
    time: string;
};
type Entry = {
    when: string;
    who: string;
    action: string;
    detail: string;
    ip: string;
};

type SecurityAuditProps = {
    events: Event[];
    audit: Entry[];
    desk: Desk;
};

export function SecurityAudit({ events, audit, desk }: SecurityAuditProps) {
    function investigate(event: Event) {
        desk.show({
            title: event.title,
            subtitle: event.detail,
            body: (
                <Details
                    entries={[
                        ['Severity', cap(event.level)],
                        ['When', event.time],
                    ]}
                />
            ),
        });
    }

    return (
        <>
            <Records
                title="Security events"
                subtitle="Failed logins, revoked sessions, rejected uploads and enrolment events"
                tableClass="[&_th:last-child]:w-[120px] [&_td:last-child]:text-right"
                actions={status(`${events.length} in 24 hours`, 'amber')}
                columns={['Event', 'Severity', 'When', '']}
                rows={events.map((event) => [
                    <div key="event" className="min-w-0">
                        <p className="truncate font-medium text-ink-800">{event.title}</p>
                        <p className="truncate text-[11.5px] text-ink-400">{event.detail}</p>
                    </div>,
                    status(
                        event.level === 'high' ? 'High' : event.level === 'medium' ? 'Medium' : 'Info',
                        event.level === 'high' ? 'rose' : event.level === 'medium' ? 'amber' : 'slate',
                    ),
                    <span key="time" className="text-[12.5px] text-ink-500">
                        {event.time}
                    </span>,
                    <Action key="investigate" size="sm" onClick={() => investigate(event)}>
                        Investigate
                    </Action>,
                ])}
            />
            <Records
                title="Audit log"
                subtitle="Who changed what, when and from where"
                actions={
                    <Action size="sm" icon="download" onClick={() => exportRecords('audit-log', audit)}>
                        Export log
                    </Action>
                }
                columns={['When', 'Who', 'Action', 'Detail', 'Source']}
                rows={audit.map((entry) => [
                    <span key="when" className="whitespace-nowrap text-[12.5px] text-ink-500">
                        {entry.when}
                    </span>,
                    <span key="who" className="font-medium text-ink-800">
                        {entry.who}
                    </span>,
                    status(entry.action, 'slate'),
                    <span key="detail" className="text-[13px] text-ink-600">
                        {entry.detail}
                    </span>,
                    <span key="ip" className="font-mono text-[11.5px] text-ink-400">
                        {entry.ip}
                    </span>,
                ])}
            />
        </>
    );
}
