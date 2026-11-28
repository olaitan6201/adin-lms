import { Action } from '@/components/ui/controls/Action';
import { type Desk, Field } from './Desk';
import { Records, status } from './Records';

type Props = {
    backups: string[][];
    metrics: [string, string, string?][];
    drillDate: string;
    runBackup: () => void;
    desk: Desk;
};

function BackupMetrics({ rows }: { rows: [string, string, string?][] }) {
    return (
        <div className="mb-4 grid gap-3 sm:grid-cols-4">
            {rows.map(([label, value]) => (
                <div key={label} className="rounded-xl border border-ink-100 bg-ink-50/60 p-3.5">
                    <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">{label}</p>
                    <p className="mt-1 text-[15px] font-semibold text-ink-900 tnum">{value}</p>
                </div>
            ))}
        </div>
    );
}

export function RecoverySettings({ backups, metrics, drillDate, runBackup, desk }: Props) {
    function restore() {
        desk.show({
            title: 'Restore',
            submit: 'Schedule restore',
            previewNotice: 'Restore preview complete. No restore was scheduled.',
            body: <Field label="Backup" options={backups.map(([name, when]) => `${name} · ${when}`)} />,
        });
    }

    return (
        <Records
            title="Backup and recovery"
            subtitle="Scheduled backups, verification status and the agreed recovery objectives"
            tableClass="[&_th:last-child]:w-[150px] [&_td:last-child]:text-right"
            actions={
                <>
                    <Action icon="save" size="sm" onClick={runBackup}>
                        Run backup now
                    </Action>
                    <Action
                        icon="refresh"
                        size="sm"
                        variant="primary"
                        disabled={!backups.length}
                        onClick={restore}
                    >
                        Restore
                    </Action>
                </>
            }
            columns={['Job', 'When', 'Size', 'Verification', 'Recovery point', '']}
            rows={backups.map(([name, when, size, verification, point]) => [
                <span key="name" className="font-medium text-ink-800">
                    {name}
                </span>,
                <span key="when" className="text-[13px] text-ink-600">
                    {when}
                </span>,
                <span key="size" className="text-[13px] tnum">
                    {size}
                </span>,
                status(verification, verification === 'Passed' ? 'emerald' : 'amber'),
                <span key="point" className="text-[12.5px] text-ink-500">
                    {point}
                </span>,
                <Action key="restore" size="sm" onClick={() => desk.notify(`Restore drill scheduled for ${drillDate}`)}>
                    Restore drill
                </Action>,
            ])}
        >
            <BackupMetrics rows={metrics} />
        </Records>
    );
}
