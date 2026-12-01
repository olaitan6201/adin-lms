import type { StudentStats } from './types';

function StatTile({ label, value, detail }: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <div className="rounded-xl border border-ink-100 bg-ink-50/60 p-3.5">
            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">{label}</p>
            <p className="mt-1 text-[13px] font-medium text-ink-800">{value}</p>
            <p className="mt-0.5 text-xs text-ink-500">{detail}</p>
        </div>
    );
}

/** The three roster figures above the student records table. */
export function StatTiles({ stats }: {
    stats: StudentStats;
}) {
    return (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <StatTile
                label="Last import"
                value={stats.import?.when ?? 'No import recorded'}
                detail={stats.import?.detail ?? 'The roster feed has not reconciled yet.'}
            />
            <StatTile
                label="Pending activation"
                value={`${stats.unlinked.toLocaleString()} students`}
                detail="Portal account not yet linked."
            />
            <StatTile
                label="Attendance alerts"
                value={`${stats.alerts.toLocaleString()} below 50%`}
                detail="HOD escalation recommended."
            />
        </div>
    );
}
