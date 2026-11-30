import InfrastructurePanel from '@/components/operations/infrastructure/InfrastructurePanel';
import type { BackupContext, DeskRoutes } from './deskTypes';
import type { Infrastructure } from '@/components/operations/infrastructure/InfrastructurePanel';
import { Link } from '@inertiajs/react';

function hostReport(infrastructure: Infrastructure): string {
    if (infrastructure.backup.state === 'snapshot') {
        return new Date(infrastructure.backup.finished_at ?? infrastructure.measured).toLocaleString();
    }

    if (infrastructure.backup.state === 'failed') {
        return 'Last run failed';
    }

    return 'No host report';
}

function tile(label: string, value: string, note: string) {
    return (
        <div
            className="rounded-xl border border-ink-100 bg-ink-50/60 p-3.5"
            key={label}
        >
            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">{label}</p>
            <p className="mt-1 text-[15px] font-semibold text-ink-900 tnum">{value}</p>
            <p className="mt-1 text-[12px] leading-relaxed text-ink-500">{note}</p>
        </div>
    );
}

export function BackupRecoveryTab({
    infrastructure,
    backup,
    routes,
}: {
    infrastructure: Infrastructure;
    backup: BackupContext;
    routes: DeskRoutes;
}) {
    const storageWarned = infrastructure.bytes >= infrastructure.settings.storage_mib * 1048576;
    const probeWarned = infrastructure.probe >= infrastructure.settings.probe_ms;

    return (
        <div className="space-y-5">
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2 xl:grid-cols-4">
                {tile(
                    'Latest host report',
                    hostReport(infrastructure),
                    backup.statusFileConfigured
                        ? 'Read from the host backup status document.'
                        : 'No status document is configured on this deployment.',
                )}
                {tile(
                    'Reporting budget',
                    backup.maxAgeHours === null ? 'Not configured' : `Within ${backup.maxAgeHours} h`,
                    'How old the host report may be before the desk flags it.',
                )}
                {tile(
                    'Registered file bytes',
                    infrastructure.bytes.toLocaleString(),
                    storageWarned ? 'At or above the storage warning level.' : 'Below the storage warning level.',
                )}
                {tile(
                    'Database round trip',
                    `${infrastructure.probe} ms`,
                    probeWarned ? 'At or above the database warning level.' : 'Below the database warning level.',
                )}
            </div>
            <InfrastructurePanel data={infrastructure} />
            <p className="text-[12.5px] text-ink-500">
                Restore runs are executed by the host operator. This desk records the evidence and the agreed budget;
                it does not trigger a restore itself. Queue and probe history also sit on the{' '}
                <Link
                    className="underline"
                    href={routes.operationsHome}
                >
                    operations desk
                </Link>
                .
            </p>
        </div>
    );
}
