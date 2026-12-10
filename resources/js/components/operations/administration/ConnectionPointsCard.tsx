import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { Link } from '@inertiajs/react';
import type { ConnectionPoint, DeskRoutes, PortabilityFormat } from './deskTypes';

const STATE_TONES: Record<string, [string, string]> = {
    configured: ['Configured', 'emerald'],
    available: ['Available', 'emerald'],
    not_configured: ['Not provisioned', 'slate'],
};

function stateBadge(state: string) {
    const [label, tone] = STATE_TONES[state] ?? [state, 'slate'];

    return <Badge tone={tone}>{label}</Badge>;
}

export function ConnectionPointsCard({ connections, routes }: { connections: ConnectionPoint[]; routes: DeskRoutes }) {
    const provisioned = connections.filter((entry) => entry.state !== 'not_configured').length;

    return (
        <RegistryPanel
            title="Connection points"
            subtitle="Sign-in, tool launches, package exchange and the inbound portal reference as provisioned for this deployment"
            actions={<Badge tone={provisioned ? 'sky' : 'amber'}>{provisioned} of {connections.length} provisioned</Badge>}
        >
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                {connections.map((entry) => (
                    <div
                        className="rounded-xl border border-ink-100 p-4"
                        key={entry.id}
                    >
                        <div className="flex items-start justify-between gap-3">
                            <div className="min-w-0">
                                <p className="text-[13.5px] font-semibold text-ink-800">{entry.name}</p>
                                <p className="mt-0.5 text-xs text-ink-500">{entry.kind}</p>
                            </div>
                            {stateBadge(entry.state)}
                        </div>
                        <p className="mt-3 text-xs text-ink-600">{entry.detail}</p>
                    </div>
                ))}
            </div>
            <Note tone="amber">
                Connection points are provisioned through the deployment environment, not a settings screen: this
                build has no institution-level integration store, so there is nothing here to connect, disconnect or
                edit in place. Records stay read-only until such a store exists.
            </Note>
            <p className="text-[12.5px] text-ink-500">
                Course-level library and tool links are opened from the offering itself; the{' '}
                <Link
                    className="underline"
                    href={routes.exchangeDesk}
                >
                    course exchange desk
                </Link>{' '}
                moves whole packages.
            </p>
        </RegistryPanel>
    );
}

export function PortabilityCard({ formats }: { formats: PortabilityFormat[] }) {
    return (
        <RegistryPanel
            title="Content portability"
            subtitle="Formats the transfer services implement, with the checks that run at the boundary"
        >
            <RegistryTable
                title="Package formats"
                columns={['Format', 'Support', 'Verification']}
            >
                {formats.map((entry) => (
                    <tr key={entry.format}>
                        <th
                            scope="row"
                            className="border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700"
                        >
                            <span className="font-medium text-ink-800">{entry.format}</span>
                            <span className="mt-0.5 block font-mono text-[11px] text-ink-400">{entry.manifest}</span>
                        </th>
                        <td className="border-t border-ink-100 px-4 py-3">
                            <Badge tone={entry.support === 'supported' ? 'emerald' : 'slate'}>
                                {entry.support === 'supported' ? 'Import and export' : entry.support}
                            </Badge>
                        </td>
                        <td className="border-t border-ink-100 px-4 py-3 text-[13px] text-ink-500">
                            {entry.validation}
                        </td>
                    </tr>
                ))}
            </RegistryTable>
        </RegistryPanel>
    );
}
