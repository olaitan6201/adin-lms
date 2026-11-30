import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Records, status } from '@/components/registry/Records';
import { RosterFeedForm } from './RosterFeedForm';
import { StructureCopyForm } from './StructureCopyForm';
import type { IntakeRoutes, PortabilityRow } from './intakeTypes';
import type { DeliveryOffering } from '@/types/registry/delivery';

const supportTones: Record<PortabilityRow['support'], string> = {
    implemented: 'emerald',
    planned: 'sky',
    absent: 'slate',
};

/**
 * The `Import and export` tab from the prototype (admin-delivery.js:44, admin-delivery-panels.js).
 * Format support comes from the desk's DeliveryPortabilityRegister rows; only a served export
 * link is clickable, and the roster replay and structure copy sit under their real endpoints.
 */
export function PortabilityTab({
    portability,
    offerings,
    routes,
}: {
    portability: PortabilityRow[] | null;
    offerings: DeliveryOffering[];
    routes: IntakeRoutes;
}) {
    return (
        <>
            <Records
                title="Import and export"
                subtitle="Reusable structures and materials, with formats reported at the support this build actually implements"
                columns={['Format', 'Support', 'Verification', 'Action']}
                rowKeys={(portability ?? []).map((row) => row.format)}
                rows={(portability ?? []).map(portabilityRow)}
            />
            {portability === null && (
                <EmptyState
                    title="Capability register not served yet"
                    description="The desk controller has to hand the DeliveryPortabilityRegister rows to this page; no format support is shown until it does."
                />
            )}
            <div className="grid gap-5 xl:grid-cols-2">
                <div className="card">
                    <div className="card-head">
                        <div className="min-w-0">
                            <h2 className="card-title">Roster feed replay</h2>
                            <p className="card-subtitle">Consume an authorised registrar registrations export</p>
                        </div>
                    </div>
                    <div className="p-5">
                        <RosterFeedForm routes={routes} />
                    </div>
                </div>
                <div className="card">
                    <div className="card-head">
                        <div className="min-w-0">
                            <h2 className="card-title">Copy teaching structure</h2>
                            <p className="card-subtitle">Grades, submissions and registrations never move</p>
                        </div>
                    </div>
                    <div className="p-5">
                        <StructureCopyForm
                            offerings={offerings}
                            routes={routes}
                        />
                    </div>
                </div>
            </div>
        </>
    );
}

function portabilityRow(row: PortabilityRow) {
    return [
        <span key="label" className="font-medium text-ink-800">
            {row.label}
        </span>,
        status(row.state, supportTones[row.support] ?? 'slate'),
        <span key="verification" className="text-[13px] text-ink-500">
            {row.verification}
        </span>,
        <span key="action" className="text-[13px] text-ink-600">
            {formatAction(row)}
        </span>,
    ];
}

function formatAction(row: PortabilityRow) {
    if (row.operation === 'export' && row.href !== null) {
        return (
            <a
                className="btn btn-outline btn-sm"
                href={row.href}
            >
                Export
            </a>
        );
    }

    if (row.operation === 'export') {
        return 'Export appears once an offering is selected and the exchange permission is held';
    }

    if (row.operation === 'import') {
        return 'Use the roster feed replay below';
    }

    if (row.operation === 'copy') {
        return 'Use the structure copy below';
    }

    return 'No action in this build';
}
