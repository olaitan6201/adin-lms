import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Link } from '@inertiajs/react';
import type { AuditContext, AuditRow, DeskRoutes, SecurityContext, SecurityEventRow } from './deskTypes';

const LEVELS: Record<string, [string, string]> = {
    high: ['High', 'rose'],
    medium: ['Medium', 'amber'],
    info: ['Info', 'slate'],
};

const cell = 'border-t border-ink-100 px-4 py-3 text-[13px] text-ink-600';

function EventRow({ row }: { row: SecurityEventRow }) {
    const [label, tone] = LEVELS[row.level] ?? ['Info', 'slate'];

    return (
        <tr>
            <th
                scope="row"
                className="border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700"
            >
                <p className="truncate font-medium text-ink-800">{row.label}</p>
                <p className="truncate text-[11.5px] text-ink-400">{row.who}</p>
            </th>
            <td className={cell}>
                <Badge tone={tone}>{label}</Badge>
            </td>
            <td className={cell}>
                <time dateTime={row.when}>{new Date(row.when).toLocaleString()}</time>
            </td>
        </tr>
    );
}

function AuditRowView({ row }: { row: AuditRow }) {
    return (
        <tr>
            <th
                scope="row"
                className="border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700"
            >
                <time
                    className="whitespace-nowrap text-[12.5px] text-ink-500"
                    dateTime={row.when}
                >
                    {new Date(row.when).toLocaleString()}
                </time>
            </th>
            <td className={`${cell} font-medium text-ink-800`}>{row.who}</td>
            <td className={cell}>
                <Badge tone="slate">{row.action}</Badge>
            </td>
            <td className={`${cell} break-words text-ink-600`}>{row.detail || row.subject}</td>
            <td className={`${cell} break-all font-mono text-[11.5px] text-ink-400`}>{row.subject}</td>
        </tr>
    );
}

export function SecurityEventsCard({ security, routes }: { security: SecurityContext; routes: DeskRoutes }) {
    return (
        <RegistryPanel
            title="Security events"
            subtitle="Failed password and authenticator checks, revoked sessions and expiries in the last 24 hours"
            actions={
                <>
                    <Badge tone={security.windowCount > 0 ? 'amber' : 'slate'}>{security.windowCount} in 24 hours</Badge>
                    <Link
                        className="btn btn-outline btn-sm"
                        href={routes.sessions}
                    >
                        Session monitor ({security.activeSessions})
                    </Link>
                </>
            }
        >
            {security.events.length === 0 ? (
                <EmptyState title="No security events in the last 24 hours." />
            ) : (
                <RegistryTable
                    title="Security events in the last 24 hours"
                    columns={['Event', 'Severity', 'When']}
                >
                    {security.events.map((row) => (
                        <EventRow
                            key={row.id}
                            row={row}
                        />
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}

export function AuditTrailCard({ audit, routes }: { audit: AuditContext; routes: DeskRoutes }) {
    return (
        <RegistryPanel
            title="Audit log"
            subtitle={`Who changed what, when, and against which record. Showing the newest ${audit.rows.length} of ${audit.total.toLocaleString()} entries.`}
            actions={
                <a
                    className="btn btn-outline btn-sm"
                    href={routes.auditExport}
                    download
                >
                    Export log
                </a>
            }
        >
            {audit.rows.length === 0 ? (
                <EmptyState title="No audit entries recorded yet." />
            ) : (
                <RegistryTable
                    title="Audit trail"
                    columns={['When', 'Who', 'Action', 'Detail', 'Subject']}
                >
                    {audit.rows.map((row) => (
                        <AuditRowView
                            key={row.id}
                            row={row}
                        />
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}
