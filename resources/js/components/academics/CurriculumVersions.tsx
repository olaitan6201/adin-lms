import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/data-display/Badge';
import { versionTarget } from './academicCoreLocation';
import { CurriculumVersionDrawer } from './CurriculumVersionDrawer';
import { RegistryPanel, RegistryTable } from './RegistryPanel';
import { VersionFilters, emptyVersionFilters, type VersionFilterState } from './VersionFilters';
import { matchesVersionFilters, versionLevels } from './versionFiltering';
import {
    statusLabel,
    type AcademicCoreProps,
    type CurriculumVersion,
} from './academicCoreTypes';

const statusTones: Record<CurriculumVersion['status'], string> = {
    draft: 'amber',
    reviewed: 'sky',
    approved: 'emerald',
};

/**
 * The Curriculum versions table. Each row is one revision of a programme pathway;
 * Open shows the full record, including every course assigned to the version.
 */
export function CurriculumVersions({ curricula, version, links }: {
    curricula: AcademicCoreProps['curricula'];
    version: AcademicCoreProps['version'];
    links: AcademicCoreProps['links'];
}) {
    const { url } = usePage<{ url: string }>();
    const [filters, setFilters] = useState<VersionFilterState>(emptyVersionFilters);
    const [resetKey, setResetKey] = useState(0);
    const visible = curricula.filter((entry) => matchesVersionFilters(entry, filters));
    const active = [filters.programme, filters.specialisation, filters.level, filters.status, filters.assignments]
        .filter((value) => value !== '')
        .length;
    const levels = versionLevels(curricula);

    function changeFilters(patch: Partial<VersionFilterState>) {
        setFilters((current) => ({ ...current, ...patch }));
    }

    function clearFilters() {
        setFilters(emptyVersionFilters);
        setResetKey((current) => current + 1);
    }

    function closeVersion() {
        router.visit(versionTarget(url, null), {
            only: ['version'],
            preserveScroll: true,
            preserveState: true,
        });
    }

    return (
        <RegistryPanel
            id="curriculum-versions"
            headingId="curriculum-versions"
            title="Curriculum versions"
            subtitle="Approved versions are kept; a change creates a new version rather than overwriting. Open a version to see its pathway, approval evidence and assigned courses."
        >
            <VersionFilters
                value={filters}
                levels={levels}
                active={active}
                change={changeFilters}
                clear={clearFilters}
                resetKey={resetKey}
                programmeHref={links.programmeOptions}
                specialisationHref={links.specialisationOptions}
            />
            {visible.length === 0 && (
                <p className="text-sm text-muted-foreground">
                    {curricula.length === 0
                        ? 'No pathway curriculum versions exist yet.'
                        : 'No curriculum versions match these filters.'}
                </p>
            )}
            {visible.length > 0 && (
                <RegistryTable
                    title="Curriculum versions"
                    columns={[
                        'Programme',
                        'Specialisation',
                        'Version',
                        'Status',
                        'Levels',
                        'Units',
                        'Approved',
                        { label: '', width: '90px' },
                    ]}
                >
                    {visible.map((entry) => (
                        <tr key={entry.id}>
                            <td className="wrap-anywhere">
                                <div className="font-medium text-ink-800">{entry.programme}</div>
                                <div className="font-mono text-[11.5px] text-ink-500">{entry.code}</div>
                            </td>
                            <td className="wrap-anywhere">
                                <div className="text-[13px] text-ink-700">{entry.pathway}</div>
                                <div className="font-mono text-[11.5px] text-ink-500">{entry.pathway_code}</div>
                            </td>
                            <td className="tnum text-[13px]">{`v${entry.version}`}</td>
                            <td>
                                <Badge tone={statusTones[entry.status]}>
                                    {statusLabel[entry.status]}
                                </Badge>
                            </td>
                            <td className="text-[13px] text-ink-500">{entry.level}</td>
                            <td className="tnum text-[13px]">{entry.units}</td>
                            <td className="text-[13px] text-ink-500">{entry.approved ?? '—'}</td>
                            <td className="text-right">
                                <Link
                                    href={versionTarget(url, entry.id)}
                                    only={['version']}
                                    preserveScroll
                                    preserveState
                                    aria-label={`Open ${entry.programme} version ${entry.version}`}
                                    className="btn btn-outline btn-sm"
                                >
                                    Open
                                </Link>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
            {version && (
                <CurriculumVersionDrawer
                    detail={version}
                    close={closeVersion}
                />
            )}
        </RegistryPanel>
    );
}
