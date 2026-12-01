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
export function CurriculumVersions({ curricula }: {
    curricula: AcademicCoreProps['curricula'];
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
                    columns={['Code', 'Programme', 'Level', 'Units', 'Version', 'Approved']}
                >
                    {curricula.map((version) => (
                        <tr key={version.id}>
                            <td className="wrap-anywhere font-mono text-[12px] font-medium text-ink-700">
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
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}
