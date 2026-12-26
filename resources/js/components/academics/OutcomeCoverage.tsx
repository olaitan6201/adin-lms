import { MappingWithdraw } from './MappingWithdraw';
import { OutcomeMappingForm } from './OutcomeMappingForm';
import { ProgrammePromises } from './ProgrammePromises';
import type { Authoring, CatalogueProps } from './catalogueTypes';
import { RegistryTable } from './RegistryPanel';

export function OutcomeCoverage({
    entries,
    courseOutcomes,
    programmeOutcomes,
    mappings,
    authoring,
}: Pick<CatalogueProps, 'entries' | 'courseOutcomes' | 'programmeOutcomes' | 'mappings'> & {
    authoring: Authoring;
}) {
    const links = new Map(
        mappings.map((mapping) => [`${mapping.course_outcome_id}:${mapping.programme_outcome_id}`, mapping]),
    );

    return (
        <>
            <h3 className="card-title">Outcome coverage</h3>
            {!courseOutcomes.length && !programmeOutcomes.length && <p>No outcomes recorded.</p>}
            {courseOutcomes.length > 0 && (
                <RegistryTable
                    title="Outcome mapping matrix"
                    columns={['Course outcome', ...programmeOutcomes.map((_, i) => `PO${i + 1}`)]}
                >
                    {courseOutcomes.map((outcome) => (
                        <MatrixRow
                            key={outcome.id}
                            outcome={outcome}
                            links={links}
                            entries={entries}
                            programmeOutcomes={programmeOutcomes}
                        />
                    ))}
                </RegistryTable>
            )}
            <h3 className="card-title">Programme promises</h3>
            <ProgrammePromises outcomes={programmeOutcomes} authoring={authoring} />
            <h3 className="card-title">Record a mapping</h3>
            <OutcomeMappingForm
                authoring={authoring}
                entries={entries}
                courseOutcomes={courseOutcomes}
                programmeOutcomes={programmeOutcomes}
            />
        </>
    );
}

function MatrixRow({ outcome, links, entries, programmeOutcomes }: {
    outcome: CatalogueProps['courseOutcomes'][number];
    links: Map<string, CatalogueProps['mappings'][number]>;
    entries: CatalogueProps['entries'];
    programmeOutcomes: CatalogueProps['programmeOutcomes'];
}) {
    const code = entries.find((entry) => entry.id === outcome.curriculum_course_id)?.code;

    return (
        <tr>
            <th scope="row" className="border-t border-ink-100 px-4 py-3 text-left text-sm">
                <span className="block font-mono text-xs text-ink-500">{code}</span>
                {outcome.statement}
                {!programmeOutcomes.length && <span className="block font-normal">Unmapped</span>}
            </th>
            {programmeOutcomes.map((promise, index) => (
                <td key={promise.id}>
                    <MatrixCell
                        link={links.get(`${outcome.id}:${promise.id}`)}
                        label={`Withdraw ${code} outcome from PO${index + 1}`}
                    />
                </td>
            ))}
        </tr>
    );
}

function MatrixCell({ link, label }: {
    link: CatalogueProps['mappings'][number] | undefined;
    label: string;
}) {
    return (
        <>
            {link ? (
                <span className="badge bg-brand-50 text-brand-700">Mapped</span>
            ) : (
                <span className="text-ink-500">Unmapped</span>
            )}
            {link?.doors.destroy && <MappingWithdraw action={link.doors.destroy} label={label} />}
        </>
    );
}
