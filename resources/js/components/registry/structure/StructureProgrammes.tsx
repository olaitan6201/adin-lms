import type { ReactNode } from 'react';
import { Records } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type { Department, Faculty, Programme, Selection, SharedProgramme, SharedProgrammeLevel, StructureProps } from './liveRecords';

type ProgrammeRecords = Pick<StructureProps, 'faculties' | 'programmes' | 'departments' | 'register'>;

type ProgrammeRow = {
    code: string;
    name: string;
    levels: string[];
    units: string | null;
    department: string;
};

const unrecorded = 'Not recorded';

function sharedLevels(programme: SharedProgramme, levels: SharedProgrammeLevel[]): string[] {
    const owned = levels.filter(level => level.academic_programme_id === programme.id);

    return owned.map(level => level.label);
}

/**
 * Programme codes are unique within each register, so one code is one row of the merged card.
 * A level belongs to the shared register record and is carried onto the department row of the same code.
 */
function programmeRows(
    programmes: Programme[],
    shared: SharedProgramme[],
    levels: SharedProgrammeLevel[],
    departments: Department[],
): ProgrammeRow[] {
    const names = new Map(departments.map(department => [department.id, department.name]));
    const rows = programmes.map(programme => ({
        code: programme.code,
        name: programme.name,
        levels: [] as string[],
        units: programme.units,
        department: names.get(programme.department_id) ?? unrecorded,
    }));
    const byCode = new Map(rows.map(row => [row.code, row]));

    for (const programme of shared) {
        const owned = sharedLevels(programme, levels);
        const row = byCode.get(programme.code);

        if (row) {
            row.levels = owned;
            continue;
        }

        byCode.set(programme.code, {
            code: programme.code,
            name: programme.name,
            levels: owned,
            units: null,
            department: 'Institution-wide',
        });
    }

    return [...byCode.values()];
}

function levelBadge(label: string) {
    const text = /^\d+$/.test(label) ? `Level ${label}` : label;

    return <Badge key={label}>{text}</Badge>;
}

function cell(content: ReactNode, className = 'text-[13px] text-ink-500') {
    return <span className={className}>{content}</span>;
}

function levelCell(labels: string[]) {
    if (labels.length === 0) {
        return cell(unrecorded);
    }

    return <span className="flex flex-wrap gap-1">{labels.map(levelBadge)}</span>;
}

function facultyCount(faculties: Faculty[]): string {
    return `${faculties.length} ${faculties.length === 1 ? 'faculty' : 'faculties'}`;
}

export function StructureProgrammes({ records, edit }: {
    records: ProgrammeRecords;
    edit: (selection: Selection) => void;
}) {
    const rows = programmeRows(records.programmes, records.register.programmes, records.register.levels, records.departments);
    const subtitle = records.faculties.length === 0
        ? 'Programme register for the institution'
        : `Programme register across the ${facultyCount(records.faculties)}`;

    return (
        <>
            <Records
                title="Programmes"
                subtitle={subtitle}
                columns={['Code', 'Programme', 'Level', 'Units', 'Department']}
                keyboardScroll
                rowKeys={rows.map(row => row.code)}
                actions={
                    <Action
                        icon="plus"
                        onClick={() => edit({ kind: 'programmes' })}
                        disabled={!records.departments.length}
                    >
                        Add programme
                    </Action>
                }
                rows={rows.map(row => [
                    cell(row.code, 'font-mono text-xs font-medium text-ink-700'),
                    cell(row.name, 'font-medium text-ink-800'),
                    levelCell(row.levels),
                    cell(row.units === null ? unrecorded : `${row.units} units`),
                    cell(row.department),
                ])}
            />
            {records.departments.length === 0 && (
                <p className="text-sm text-ink-600">Add a department before creating a programme.</p>
            )}
        </>
    );
}
