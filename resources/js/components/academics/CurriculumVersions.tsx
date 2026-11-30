import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/data-display/Badge';
import { RegistryPanel, RegistryTable } from './RegistryPanel';
import { statusLabel, type AcademicCoreProps, type CurriculumVersion } from './academicCoreTypes';

const statusTones: Record<CurriculumVersion['status'], string> = {
    draft: 'amber',
    reviewed: 'sky',
    approved: 'emerald',
};

/**
 * The Curriculum versions table: one row per programme curriculum version.
 */
export function CurriculumVersions({ curricula, workspace, selected }: {
    curricula: AcademicCoreProps['curricula'];
    workspace: string;
    selected?: string;
}) {
    return (
        <RegistryPanel
            id="curriculum-versions"
            title="Curriculum versions"
            subtitle="Approved versions are retained; changes create a new version rather than overwriting"
        >
            {curricula.length === 0 && (
                <p className="text-sm text-muted-foreground">No pathway curriculum versions exist yet.</p>
            )}
            {curricula.length > 0 && (
                <RegistryTable
                    title="Curriculum versions"
                    columns={['Code', 'Programme', 'Level', 'Units', 'Version', 'Approved', '']}
                >
                    {curricula.map((version) => (
                        <tr
                            key={version.id}
                            className={version.id === selected ? 'bg-muted/40' : undefined}
                        >
                            <td className="wrap-anywhere font-mono text-xs text-ink-700">
                                {version.code}
                            </td>
                            <td className="wrap-anywhere font-medium text-ink-800">
                                {version.programme}
                            </td>
                            <td>
                                <Badge tone="slate">
                                    {version.level}
                                </Badge>
                            </td>
                            <td className="tnum text-[13px]">
                                {version.units}
                            </td>
                            <td>
                                <Badge tone={statusTones[version.status]}>
                                    {`v${version.version} ${statusLabel[version.status].toLowerCase()}`}
                                </Badge>
                            </td>
                            <td className="text-[13px] text-ink-500">
                                {version.approved ?? 'Not approved'}
                            </td>
                            <td className="text-right">
                                <Link
                                    href={mappingTarget(workspace, version)}
                                    aria-label={`Map outcomes for ${version.name}`}
                                    className="btn btn-outline btn-sm"
                                >
                                    Map outcomes
                                </Link>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}

/**
 * Deep link into the Outcome mapping tab with this version selected.
 */
function mappingTarget(workspace: string, version: CurriculumVersion): string {
    const query = new URLSearchParams({
        curriculum: version.id,
        section: 'mapping',
    });

    return `${workspace}?${query}`;
}
