import { RegistryTable } from './RegistryPanel';
import type { Curriculum } from './academicCoreTypes';

export function OutcomeHeatmap({ curriculum }: { curriculum: Curriculum }) {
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
                    <th
                        scope="row"
                        className="wrap-anywhere whitespace-normal px-3 py-2 text-left"
                    >
                        <span className="block font-mono text-xs text-ink-500">{`CO${row + 1}`}</span>
                        {outcome.name}
                    </th>
                    {programmeOutcomes.map((programme, column) => (
                        <td key={programme.id}>
                            {covered.has(`${outcome.id}:${programme.id}`) ? (
                                <span className="block rounded bg-brand-50 px-2 py-1 text-center text-[12px] font-medium text-brand-700">
                                    Mapped
                                </span>
                            ) : (
                                <span className="block rounded bg-ink-50 px-2 py-1 text-center text-[12px] text-ink-400">
                                    <span className="sr-only">{`Not mapped to PO${column + 1}`}</span>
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

export function OutcomeLegend() {
    return (
        <div className="flex flex-wrap items-center gap-4 border-t border-ink-100 pt-4 text-[11.5px] text-ink-500">
            <span className="flex items-center gap-1.5">
                <span className="h-3 w-3 rounded bg-brand-500/85" />
                Mapped
            </span>
            <span className="flex items-center gap-1.5">
                <span className="h-3 w-3 rounded bg-ink-100" />
                Not mapped
            </span>
        </div>
    );
}
