import { Details, cap, status } from '@/components/registry/Records';
import { Card } from '@/components/ui/layout/Card';
import type { CourseDefinition, CoursePrerequisite } from '@/types/registry/course';

type CourseOverviewProps = {
    definition: CourseDefinition;
    department: string | null;
    listedAt: string | null;
    listings: number;
    prerequisites: CoursePrerequisite[];
};

function requirement(definition: CourseDefinition): string {
    if (definition.compulsory) {
        return 'Compulsory';
    }

    return definition.requirementMode === null ? 'Optional' : cap(definition.requirementMode);
}

function facts({ definition, department, listedAt, listings }: CourseOverviewProps): [string, string][] {
    return [
        ['Department', department ?? 'No department recorded'],
        ['Registered on', listedAt ?? 'No creation date recorded'],
        ['Curriculum', definition.programme ?? 'Curriculum without a programme'],
        ['Curriculum version', definition.version === null ? '—' : `v${definition.version}`],
        ['Credits', definition.credits],
        ['Academic level', definition.level ?? '—'],
        ['Semester position', String(definition.semesterPosition)],
        ['Requirement', requirement(definition)],
        ['Category', definition.category === null ? '—' : cap(definition.category.replaceAll('_', ' '))],
        ['Curriculum listings', String(listings)],
    ];
}

function Prerequisites({ prerequisites }: { prerequisites: CoursePrerequisite[] }) {
    return (
        <Card
            title="Entry requirement"
            subtitle="Courses recorded as required before this listing"
            actions={prerequisites.length > 0 ? status(`${prerequisites.length} recorded`) : null}
        >
            {prerequisites.length === 0 ? (
                <p className="text-[13px] text-ink-500">No prerequisite course is recorded for this listing.</p>
            ) : (
                <ul className="space-y-2">
                    {prerequisites.map((prerequisite) => (
                        <li key={prerequisite.id} className="text-[13px] leading-relaxed text-ink-700">
                            <span className="font-mono text-[12.5px] text-ink-500">{prerequisite.code ?? '—'}</span>
                            {prerequisite.title === null ? '' : ` · ${prerequisite.title}`}
                        </li>
                    ))}
                </ul>
            )}
        </Card>
    );
}

export function CourseOverview(props: CourseOverviewProps) {
    const { definition } = props;

    return (
        <>
            <Card
                title="Course overview"
                subtitle="The purpose and outline recorded for this listing"
                actions={status(definition.state === null ? 'Not approved' : cap(definition.state))}
            >
                <div className="space-y-5">
                    <section>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.1em] text-ink-400">Purpose</p>
                        <p className="mt-1.5 max-w-3xl text-[13.5px] leading-relaxed text-ink-700">{definition.purpose}</p>
                    </section>
                    <section>
                        <p className="text-[11px] font-semibold uppercase tracking-[0.1em] text-ink-400">Course outline</p>
                        <p className="mt-1.5 max-w-3xl text-[13.5px] leading-relaxed text-ink-700">
                            {definition.outline ?? 'No outline recorded for this listing.'}
                        </p>
                    </section>
                </div>
            </Card>
            <div className="grid gap-4 lg:grid-cols-2">
                <Card title="Catalogue definition">
                    <Details entries={facts(props)} />
                </Card>
                <Prerequisites prerequisites={props.prerequisites} />
            </div>
        </>
    );
}
