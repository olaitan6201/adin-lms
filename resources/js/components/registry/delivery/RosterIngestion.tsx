import { Records, Metrics, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import type { RosterStudent } from '@/types/registry/delivery';

export function RosterIngestion({
    offerings,
    rosterMetrics,
    roster,
    remove,
}: {
    offerings: {
        code: string;
        students: number;
        state: string;
    }[];
    rosterMetrics: [string, string, string?][];
    roster: RosterStudent[];
    remove: (id: string) => void;
}) {
    const offering = offerings[0];

    return (
        <Records
            tableClass="[&_th:last-child]:w-[100px] [&_td:last-child]:text-right"
            title="Roster ingestion"
            subtitle={
                offering
                    ? `${offering.code} · ${offering.students} enrolled from the institutional enrolment feed`
                    : undefined
            }
            actions={status('Feed: nightly CSV', 'sky')}
            columns={['Matric number', 'Student', 'Programme', 'Status', '']}
            rows={roster.map((s) => [
                <span key="matric" className="font-mono text-[12px] text-ink-700">{s.matric}</span>,
                <span key="name" className="font-medium text-ink-800">{s.name}</span>,
                <span key="programme" className="text-[13px] text-ink-600">{s.programme}</span>,
                status(s.status === 'active' ? 'Enrolled' : 'Pending', s.status === 'active' ? 'emerald' : 'amber'),
                <Action
                    key="remove"
                    size="sm"
                    variant="ghost"
                    onClick={() => remove(s.id)}
                >
                    Remove
                </Action>,
            ])}
        >
            <Metrics rows={rosterMetrics} />
        </Records>
    );
}
