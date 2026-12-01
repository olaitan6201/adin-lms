import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { CurriculumOutcomes } from './CurriculumOutcomes';
import { Disclosure } from './Disclosure';
import { OutcomeHeatmap, OutcomeLegend } from './OutcomeHeatmap';
import { RegistryPanel } from './RegistryPanel';
import type { AcademicCoreProps } from './academicCoreTypes';

type MappingProps = Pick<AcademicCoreProps, 'curriculum' | 'edit'> & {
    actions: Pick<AcademicCoreProps['actions'], 'courseOutcome' | 'programmeOutcome' | 'mapping'>;
};

/**
 * Top-level outcome mapping desk: the course outcome to programme outcome matrix
 * for one curriculum version, with the editors that record it.
 */
export function OutcomeMappingPanel({ curriculum, edit, actions }: MappingProps) {
    const editable = curriculum !== null && curriculum.status === 'draft' && edit ? actions : undefined;

    return (
        <RegistryPanel
            id="outcome-mapping"
            title="Course outcome to programme outcome mapping"
            actions={
                <div className="flex flex-wrap items-center justify-end gap-2">
                    {curriculum?.framework_revision && (
                        <Badge tone="emerald">{curriculum.framework_revision}</Badge>
                    )}
                    <Action
                        disabled
                        icon="download"
                        size="sm"
                        variant="outline"
                    >
                        Export matrix
                    </Action>
                </div>
            }
        >
            {curriculum === null && (
                <p className="text-sm text-muted-foreground">
                    Choose a version in Programme versions to review its outcome mapping.
                </p>
            )}
            {curriculum !== null && (
                <section className="space-y-3">
                    <OutcomeHeatmap curriculum={curriculum} />
                    <OutcomeLegend />
                    <Disclosure label="Record outcomes and mappings">
                        <CurriculumOutcomes
                            curriculum={curriculum}
                            actions={editable}
                        />
                    </Disclosure>
                </section>
            )}
        </RegistryPanel>
    );
}
