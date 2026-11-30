import { Fragment } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type { Department, Programme, Selection } from './liveRecords';

function programmeBadges(programme: Programme, labels: string[]) {
    if (labels.length === 0) {
        return <Badge key={programme.id}>{programme.code}</Badge>;
    }

    return labels.map(label => (
        <Badge key={`${programme.id}-${label}`}>
            {/^\d+$/.test(label) ? `${programme.code} L${label}` : `${programme.code} ${label}`}
        </Badge>
    ));
}

function departmentMeta(department: Department): string[] {
    const { programme_count: programmeCount, active_lecturer_count: lecturers, active_imported_student_count: students } = department;
    const entries = [
        `${programmeCount} ${programmeCount === 1 ? 'programme' : 'programmes'}`,
        `${lecturers} ${lecturers === 1 ? 'lecturer' : 'lecturers'}`,
    ];

    if (students !== null) {
        entries.push(`${students} ${students === 1 ? 'student' : 'students'}`);
    }

    return entries;
}

export function DepartmentHierarchyRow({ department, programmes, levelsByCode, edit }: {
    department: Department;
    programmes: Programme[];
    levelsByCode: Map<string, string[]>;
    edit: (selection: Selection) => void;
}) {
    const meta = departmentMeta(department);

    return (
        <li className="rounded-lg border border-ink-100 bg-ink-50/60 p-3">
            <div className="flex flex-wrap items-center justify-between gap-2">
                <div className="flex min-w-0 items-center gap-2.5">
                    <span className="grid h-7 w-7 shrink-0 place-items-center rounded-md bg-white text-[10px] font-bold text-ink-600">
                        {department.code}
                    </span>
                    <span className="min-w-0 wrap-anywhere text-[13px] font-medium text-ink-800">{department.name}</span>
                </div>
                <div className="flex flex-wrap items-center gap-x-2 gap-y-1 text-[11.5px] text-ink-500">
                    {meta.map((entry, index) => (
                        <Fragment key={entry}>
                            {index > 0 && <span aria-hidden="true" className="text-ink-300">|</span>}
                            <span>{entry}</span>
                        </Fragment>
                    ))}
                    <Action
                        variant="ghost"
                        size="sm"
                        aria-label={`Manage department ${department.name}`}
                        onClick={() => edit({ kind: 'departments', record: department })}
                    >
                        Manage department
                    </Action>
                </div>
            </div>
            {programmes.length > 0 && (
                <div className="mt-2.5 flex flex-wrap gap-1 [&>.badge]:max-w-full [&>.badge]:wrap-anywhere [&>.badge]:whitespace-normal">
                    {programmes.map(programme => programmeBadges(programme, levelsByCode.get(programme.code) ?? []))}
                </div>
            )}
        </li>
    );
}
