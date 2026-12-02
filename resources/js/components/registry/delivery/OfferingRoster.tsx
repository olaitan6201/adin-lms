import { usePage } from '@inertiajs/react';
import { Metrics, Records, status } from '@/components/registry/Records';
import { enrolmentLabels, type DeliveryRoster, type DeliveryOffering } from '@/types/registry/delivery';

const enrolmentTones: Record<string, string> = {
    registered: 'emerald',
    withdrawn: 'rose',
};

/**
 * The roster of one offering, served on the desk page for the reference the drawer asked for. The body
 * reads the page prop rather than a copy taken when the drawer opened, so the drawer follows its own
 * reload instead of showing the roster of the offering it happened to be opened for first.
 */
export function OfferingRoster({ offering }: { offering: DeliveryOffering }) {
    const roster = usePage<{ roster: DeliveryRoster | null }>().props.roster;
    const loaded = roster?.offering.id === offering.id ? roster : null;

    if (loaded === null) {
        return (
            <p
                role="status"
                className="text-[13px] text-ink-500"
            >
                Loading the roster for this offering…
            </p>
        );
    }

    return (
        <Records
            title="Enrolment roster"
            subtitle={`${loaded.offering.course ?? 'This offering'} · ${loaded.rows.length} feed records`}
            rowKeys={loaded.rows.map((row) => `${row.matric ?? 'no-matric'}-${row.name}`)}
            empty="No learner has been consumed from the registrar feed for this offering yet."
            columns={['Student', 'Status', 'Recorded']}
            rows={loaded.rows.map((row) => [
                <div key="student" className="min-w-0">
                    <p className="truncate font-medium text-ink-800">
                        {row.name}
                    </p>
                    <p className="truncate font-mono text-[11px] text-ink-400">
                        {row.matric ?? 'Matric not issued'} · {row.programme ?? 'No session yet'}
                    </p>
                </div>,
                status(enrolmentLabels[row.status] ?? row.status, enrolmentTones[row.status]),
                <span key="recorded" className="text-[13px] text-ink-600">
                    {row.enrolledAt ?? 'Not recorded'}
                </span>,
            ])}
        >
            <Metrics rows={loaded.metrics} />
        </Records>
    );
}
