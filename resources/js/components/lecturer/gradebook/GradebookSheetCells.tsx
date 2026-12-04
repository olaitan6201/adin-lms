import type { ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { RecordName } from '@/components/assessments/RecordDetails';
import { ScoreCell } from '@/components/lecturer/gradebook/ScoreCell';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import type {
    LecturerGradebookColumn,
    LecturerGradebookRow,
} from '@/types/lecturer/gradebook';

function gradeTone(grade: string | null): string {
    if (grade === 'A') {
        return 'emerald';
    }

    return grade === 'F' ? 'rose' : 'slate';
}

function computeResult(url: string) {
    router.post(
        url,
        {},
        {
            preserveScroll: true,
            only: ['sheet', 'policy', 'history', 'release'],
        },
    );
}

export function sheetCells(columns: LecturerGradebookColumn[], row: LecturerGradebookRow): ReactNode[] {
    const marks = row.marks.map((mark, index) => {
        const column = columns[index];

        if (mark.editable && column?.score) {
            return (
                <ScoreCell
                    key={`mark-${column.id}`}
                    score={column.score}
                    enrolment={row.id}
                    maximum={column.maximum}
                    value={mark.value}
                    student={row.student}
                    item={column.title}
                />
            );
        }

        return (
            <span key={`mark-${index}`} className="tnum text-[13px]">
                {mark.points}
            </span>
        );
    });

    return [
        <RecordName key="student" name={row.student} meta={row.matric} />,
        ...marks,
        <span key="total" className="tnum text-[13px] font-semibold text-ink-900">
            {row.total ?? '—'}
        </span>,
        <Badge key="grade" tone={gradeTone(row.grade)}>
            {row.grade ?? '—'}
        </Badge>,
        <span key="state" className="flex flex-wrap items-center gap-2">
            <Badge tone={row.stageTone}>{row.stageLabel}</Badge>
            {row.compute !== null && (
                <Action
                    size="sm"
                    variant="ghost"
                    title="Compute the result from the marks recorded on every item."
                    onClick={() => {
                        computeResult(row.compute ?? '');
                    }}
                >
                    Compute
                </Action>
            )}
        </span>,
    ];
}
