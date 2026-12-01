import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { CoreSelection } from './CoreSelection';
import { CurriculumOutcomes } from './CurriculumOutcomes';
import { RegistryPanel, RegistryTable } from './RegistryPanel';
import type { AcademicCoreProps, Curriculum } from './academicCoreTypes';

type MappingProps = Pick<AcademicCoreProps, 'curriculum' | 'curricula' | 'edit'> & {
    workspace: string;
    actions: Pick<AcademicCoreProps['actions'], 'courseOutcome' | 'programmeOutcome' | 'mapping'>;
};

/**
 * Top-level outcome mapping desk: the course outcome to programme outcome matrix
 * for one curriculum version, with the editors that record it.
 */
export function OutcomeMappingPanel({ curriculum, curricula, workspace, edit, actions }: MappingProps) {
    const editable = curriculum !== null && curriculum.status === 'draft' && edit ? actions : undefined;

    return (
        <RegistryPanel
            id="outcome-mapping"
            title="Course outcome to programme outcome mapping"
            subtitle="Course outcomes mapped to the programme outcomes quality assurance reports against"
            actions={curriculum === null ? undefined : (
                <Badge tone="emerald">
                    {`Framework: ${curriculum.framework_revision || 'not recorded'}`}
                </Badge>
            )}
        >
            <CoreSelection
                workspace={workspace}
                kind="curriculum"
                records={curricula}
                selected={curriculum?.id}
            />
            {curriculum === null && (
                <p className="text-sm text-muted-foreground">
                    Choose a curriculum version to review its outcome mapping.
                </p>
            )}
            {curriculum !== null && (
                <section className="space-y-3">
                    <h3 className="wrap-anywhere text-base font-semibold">
                        {curriculum.name}
                    </h3>
                    <OutcomeMatrix curriculum={curriculum} />
                    <p className="text-[11.5px] text-ink-500">
                        Mapped means the course outcome contributes to that programme outcome. The register records the
                        contribution only; it holds no 0 to 3 weight per pair, so no shading scale is published.
                    </p>
                    <Note tone="emerald">
                        The audit trail records each mapping added to a draft; removing one deletes the row and leaves
                        no audit entry. Quality assurance checks every approved version, not one session.
                    </Note>
                    <CurriculumOutcomes
                        curriculum={curriculum}
                        actions={editable}
                    />
                </section>
            )}
        </RegistryPanel>
    );
}

function OutcomeMatrix({ curriculum }: { curriculum: Curriculum }) {
    const { courseOutcomes, programmeOutcomes, mappings } = curriculum;
    const covered = new Set(mappings.map((mapping) => `${mapping.courseId}:${mapping.programmeId}`));

    if (courseOutcomes.length === 0 || programmeOutcomes.length === 0) {
        return (
            <p className="text-sm text-muted-foreground">
                The matrix needs at least one course outcome and one programme outcome.
            </p>
        );
    }

    return (
        <RegistryTable
            title="Outcome mapping matrix"
            columns={['Course outcome', ...programmeOutcomes.map((_, index) => `PO${index + 1}`)]}
        >
            {courseOutcomes.map((outcome, row) => (
                <tr key={outcome.id}>
                    <th scope="row" className="wrap-anywhere whitespace-normal px-3 py-2 text-left">
                        <span className="block font-mono text-xs text-ink-500">
                            {`CO${row + 1}`}
                        </span>
                        {outcome.name}
                    </th>
                    {programmeOutcomes.map((programme, column) => (
                        <td key={programme.id}>
                            {covered.has(`${outcome.id}:${programme.id}`) ? (
                                <Badge tone="emerald">
                                    Mapped
                                </Badge>
                            ) : (
                                <span className="text-ink-500">
                                    <span className="sr-only">
                                        {`Not mapped to PO${column + 1}`}
                                    </span>
                                    —
                                </span>
                            )}
                        </td>
                    ))}
                </tr>
            ))}
        </RegistryTable>
    );
}
