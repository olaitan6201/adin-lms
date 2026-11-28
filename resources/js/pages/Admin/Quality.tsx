import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { RegistryFigures, RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { status } from '@/components/registry/Records';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Note } from '@/components/ui/feedback/Note';

type Version = {
    programme: string;
    version: number;
    framework: string | null;
    href: string;
};
type Props = {
    approvedCount: number;
    reviewedCount: number;
    catalogueHref: string;
    evidence: (Version & {
        mapped: number;
        outcomes: number;
    })[];
    queue: Version[];
};

const rowHeader = 'border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700';

function VersionLink({ row }: { row: Version }) {
    return (
        <Link className="link" href={row.href}>
            {row.programme} · v{row.version}
        </Link>
    );
}

export default function Quality({ approvedCount, reviewedCount, catalogueHref, evidence, queue }: Props) {
    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="QA and compliance" />
            <PageHeader
                eyebrow="Quality assurance"
                title="QA and compliance"
                description="Inspect outcome coverage in approved curricula and track versions awaiting approval."
            />
            <Note>
                This desk reads the institutional compliance record. Nothing here publishes a curriculum, grades an
                attempt or releases a result.
            </Note>
            <RegistryPanel
                title="Catalogue overview"
                subtitle="Institution-wide curriculum versions"
                actions={
                    <Link className="btn btn-outline btn-sm" href={catalogueHref}>
                        Open catalogue
                    </Link>
                }
            >
                <RegistryFigures values={{ 'Approved versions': approvedCount, 'Awaiting approval': reviewedCount }} />
            </RegistryPanel>
            <RegistryPanel
                title="Outcome mapping evidence"
                subtitle={`Showing ${evidence.length} of ${approvedCount} approved versions. Open a version to inspect its mapping matrix.`}
            >
                {evidence.length ? (
                    <RegistryTable
                        title="Approved curriculum evidence"
                        columns={['Programme version', 'Framework revision', 'Programme outcomes mapped']}
                    >
                        {evidence.map((row) => (
                            <tr key={row.href}>
                                <th scope="row" className={rowHeader}>
                                    <VersionLink row={row} />
                                </th>
                                <td>{row.framework || 'Not recorded'}</td>
                                <td className="tnum">{row.outcomes ? `${row.mapped} of ${row.outcomes}` : 'No outcomes recorded'}</td>
                            </tr>
                        ))}
                    </RegistryTable>
                ) : (
                    <EmptyState title="No approved curriculum versions to inspect." />
                )}
            </RegistryPanel>
            <RegistryPanel
                title="Review queue"
                subtitle={`Showing ${queue.length} of ${reviewedCount} reviewed versions awaiting approval.`}
            >
                {queue.length ? (
                    <RegistryTable title="Versions awaiting approval" columns={['Programme version', 'State']}>
                        {queue.map((row) => (
                            <tr key={row.href}>
                                <th scope="row" className={rowHeader}>
                                    <VersionLink row={row} />
                                </th>
                                <td>{status('Awaiting approval', 'amber')}</td>
                            </tr>
                        ))}
                    </RegistryTable>
                ) : (
                    <EmptyState title="No reviewed versions are awaiting approval." />
                )}
            </RegistryPanel>
        </main>
    );
}
