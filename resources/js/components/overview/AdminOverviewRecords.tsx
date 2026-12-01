import { Card } from '@/components/ui/layout/Card';
import { Badge } from '@/components/ui/data-display/Badge';
import { Action } from '@/components/ui/controls/Action';
import { Table } from '@/components/ui/data-display/Table';
import type { AdminOverviewData } from '@/types/insights/adminOverview';

const STATES: Record<string, { tone: string; label: string }> = {
    good: { tone: 'emerald', label: 'On target' },
    warn: { tone: 'amber', label: 'Watch' },
    unknown: { tone: 'slate', label: 'Not measured' },
};

export function ServiceHealth({ service }: { service: AdminOverviewData['service'] }) {
    return (
        <Card title="Service health" subtitle={service.subtitle}>
            {service.metrics.length > 0 && (
                <ul className="divide-y divide-ink-100">
                    {service.metrics.map(metric => {
                        const state = STATES[metric.state] ?? STATES.unknown;
                        return (
                            <li key={metric.label} className="flex items-center justify-between gap-3 py-2.5">
                                <span className="text-[13px] text-ink-600">{metric.label}</span>
                                <span className="flex shrink-0 items-center gap-2">
                                    <span
                                        className="whitespace-nowrap text-[13px] font-semibold text-ink-800 tnum"
                                        title={`Target ${metric.target}`}
                                    >
                                        {metric.value}
                                    </span>
                                    <Badge tone={state.tone}>{state.label}</Badge>
                                </span>
                            </li>
                        );
                    })}
                </ul>
            )}
            {service.metrics.length === 0 && (
                <p className="text-sm text-ink-600">No service targets are recorded for this host.</p>
            )}
            {service.backup && (
                <div className="mt-4 rounded-xl bg-ink-50 p-3.5">
                    <p className="text-[12px] font-semibold text-ink-700">{service.backup.title}</p>
                    <p className="mt-0.5 text-xs text-ink-500">{service.backup.note}</p>
                </div>
            )}
        </Card>
    );
}

export function Approvals({ approvals }: { approvals: AdminOverviewData['approvals'] }) {
    return (
        <Card
            title="Approval queue"
            subtitle="Up to twelve items awaiting an officer's action, grouped by source"
            actions={<Badge tone="amber">{approvals.length} listed</Badge>}
        >
            <Table
                columns={['Item', 'Type', 'Requested by', 'Waiting', 'Action']}
                empty="Nothing is waiting for approval."
                rowKeys={approvals.map(item => item.id)}
                rows={approvals.map(item => [
                    <div key="item" className="flex items-center gap-2">
                        <span
                            aria-hidden="true"
                            className={`h-1.5 w-1.5 shrink-0 rounded-full ${item.level === 'high' ? 'bg-rose-500' : 'bg-amber-500'}`}
                        />
                        <span className="font-medium text-ink-800">{item.title}</span>
                    </div>,
                    <Badge key="kind" tone="slate">{item.status}</Badge>,
                    <span key="requester" className="text-[13px] text-ink-500">
                        {item.requestedBy}
                    </span>,
                    <span key="waiting" className="text-[13px] text-ink-500">
                        {item.waiting}
                    </span>,
                    <Action
                        key="action"
                        href={item.href}
                        size="sm"
                        aria-label={`Review ${item.title}`}
                    >
                        Review
                    </Action>,
                ])}
            />
        </Card>
    );
}

export function RecentActivity({ activity }: { activity: AdminOverviewData['activity'] }) {
    return (
        <Card title="Recent activity" subtitle="Audit-worthy events from the last 24 hours">
            {activity.length ? (
                <ol className="grid grid-cols-1 gap-x-8 gap-y-4 border-l border-ink-100 pl-5 lg:grid-cols-2">
                    {activity.map(event => (
                        <li key={event.id} className="relative">
                            <span className="absolute -left-[25px] top-1.5 size-2.5 rounded-full border-2 border-white bg-brand-500" />
                            <p className="text-[13px] leading-relaxed text-ink-700">
                                <span className="font-semibold text-ink-900">{event.who}</span> {event.action}
                            </p>
                            <p className="mt-0.5 text-[11px] text-ink-400">{event.when}</p>
                        </li>
                    ))}
                </ol>
            ) : (
                <p className="text-sm text-ink-600">No audit events were recorded in the last 24 hours.</p>
            )}
        </Card>
    );
}
