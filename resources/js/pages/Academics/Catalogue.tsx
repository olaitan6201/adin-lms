import { CurriculumDecisionForm } from '@/components/academics/CurriculumDecisionForm';
import { CurriculumForkForm } from '@/components/academics/CurriculumForkForm';
import { Head, Link } from '@inertiajs/react';
import type { CatalogueProps } from '../../components/academics/catalogueTypes';
import { CatalogueCourses } from '../../components/academics/CatalogueCourses';
import { OutcomeCoverage } from '../../components/academics/OutcomeCoverage';
import { DeskHeading } from '../../components/academics/DeskHeading';
import { RegistryPanel } from '@/components/academics/RegistryPanel';

export default function Catalogue({
    approverName,
    versions,
    version,
    entries,
    levels,
    courseOutcomes,
    programmeOutcomes,
    mappings,
    prerequisites,
}: CatalogueProps) {
    const base = '/academics/curriculum';

    return (
        <main className="w-full min-w-0 space-y-5">
            <Head title="Curriculum catalogue" />
            <DeskHeading area="Academic registry" title="Curriculum catalogue">
                Select a curriculum version to inspect course requirements, academic levels and outcome coverage.
            </DeskHeading>
            <RegistryPanel title="Programme versions" subtitle="Select a curriculum revision">
                <nav aria-label="Curriculum versions">
                    {versions.length ? (
                        <ul className="flex flex-wrap gap-2">
                            {versions.map((v) => (
                                <li key={v.id}>
                                    <Link
                                        className={`btn btn-sm transition-none focus-visible:outline-solid focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-brand-800 focus-visible:ring-0 ${
                                            v.id === version?.id
                                                ? 'bg-brand-700 text-white hover:bg-brand-800'
                                                : 'btn-outline border-ink-500'
                                        }`}
                                        aria-current={v.id === version?.id ? 'page' : undefined}
                                        href={`${base}/${v.id}`}
                                    >
                                        {v.name} · v{v.version} · {v.status}
                                    </Link>
                                </li>
                            ))}
                        </ul>
                    ) : (
                        <p>No versions yet.</p>
                    )}
                </nav>
            </RegistryPanel>
            {version?.pathway && (
                <RegistryPanel
                    title={`${version.pathway.specialization} · ${version.pathway.programme}`}
                    subtitle={`Version ${version.version} · ${version.status}`}
                >
                    {version.framework_revision && <p>{version.framework_revision}</p>}
                    {version.approved_at && approverName && (
                        <p>Approved {new Date(version.approved_at).toLocaleString()} by {approverName}</p>
                    )}
                    {version.detail && (
                        <Link href={version.detail} className="btn btn-outline">Open exact version</Link>
                    )}
                </RegistryPanel>
            )}
            {version?.id && !version.pathway && (
                <>
                    <RegistryPanel
                        title="Course catalogue"
                        subtitle={`${version.framework_revision} · v${version.version} (${version.status})`}
                    >
                        {version.approved_at && (
                            <p className="break-words">
                                Approved {new Date(version.approved_at).toLocaleString()} by {approverName}
                            </p>
                        )}
                        <CatalogueCourses
                            entries={entries}
                            levels={levels}
                            prerequisites={prerequisites}
                            courseOutcomes={courseOutcomes}
                            authoring={version.authoring}
                        />
                        <CurriculumDecisionForm status={version.status} actions={version.actions} />
                        {version.authoring.fork && version.status === 'approved' && (
                            <CurriculumForkForm action={version.authoring.fork} version={version.version} />
                        )}
                    </RegistryPanel>
                    <RegistryPanel title="Outcome mapping" subtitle="Course outcomes and programme coverage">
                        <OutcomeCoverage
                            entries={entries}
                            courseOutcomes={courseOutcomes}
                            programmeOutcomes={programmeOutcomes}
                            mappings={mappings}
                            authoring={version.authoring}
                        />
                    </RegistryPanel>
                </>
            )}
        </main>
    );
}
