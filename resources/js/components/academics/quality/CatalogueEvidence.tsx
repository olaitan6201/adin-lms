import { Link } from '@inertiajs/react';
import { RegistryFigures, RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { EmptyState } from '@/components/ui/feedback/EmptyState';

export type CatalogueVersion = {
    programme: string;
    version: number;
    framework: string | null;
    href: string;
};

type Props = {
    approvedCount: number;
    reviewedCount: number;
    catalogueHref: string;
    evidence: (CatalogueVersion & {
        mapped: number;
        outcomes: number;
    })[];
};

const rowHeader = 'border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700';

function VersionLink({ row }: { row: CatalogueVersion }) {
    return (
        <Link
            className="link"
            href={row.href}
        >
            {row.programme} · v{row.version}
        </Link>
    );
}

/** The catalogue evidence the QA desk has always published, kept apart from the run record. */
export function CatalogueEvidence({ approvedCount, reviewedCount, catalogueHref, evidence }: Props) {
    return (
        <>
            <RegistryPanel
                title="Catalogue overview"
                subtitle="Curriculum versions on the programme catalogue"
                actions={
                    <Link
                        className="btn btn-outline btn-sm"
                        href={catalogueHref}
                    >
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
                {evidence.length === 0 && (
                    <EmptyState title="No approved curriculum versions to inspect." />
                )}
                {evidence.length > 0 && (
                    <RegistryTable
                        columns={['Programme version', 'Framework revision', 'Programme outcomes mapped']}
                        title="Approved curriculum evidence"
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
                )}
            </RegistryPanel>
        </>
    );
}
