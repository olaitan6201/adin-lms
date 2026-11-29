import { useMemo, useState } from 'react';
import { exportSheet } from '@/lib/csv';
import { gradebookStageLabels } from '@/types/assessments/gradebookDesk';
import type {
    GradebookColumn,
    GradebookRow,
    GradebookStage,
} from '@/types/assessments/gradebookDesk';

function matchesStage(row: GradebookRow, stage: GradebookStage | '') {
    return stage === '' || (row.state ?? 'uncomputed') === stage;
}

function matchesTerm(row: GradebookRow, term: string) {
    const needle = term.trim().toLowerCase();

    return (
        needle === '' ||
        row.student.toLowerCase().includes(needle) ||
        row.matric.toLowerCase().includes(needle)
    );
}

function fileBase(course: string) {
    return course.toLowerCase().replace(/[^a-z0-9]+/gu, '-').replace(/^-|-$/gu, '') || 'gradebook';
}

/**
 * Reads the score sheet state: which learners are shown and how the shown rows are exported.
 */
export function useGradebookSheet(course: string, columns: GradebookColumn[], rows: GradebookRow[]) {
    const [stage, setStage] = useState<GradebookStage | ''>('');
    const [term, setTerm] = useState('');

    const visible = useMemo(
        () => rows.filter((row) => matchesStage(row, stage) && matchesTerm(row, term)),
        [rows, stage, term],
    );

    function download() {
        const headings = [
            'Student',
            'Matric',
            ...columns.map((column) => `${column.title} /${column.maximum}`),
            'Total',
            'Grade',
            'Standing',
        ];
        const cells = visible.map((row) => [
            row.student,
            row.matric,
            ...row.marks,
            row.total ?? '—',
            row.grade ?? '—',
            gradebookStageLabels[row.state ?? 'uncomputed'],
        ]);

        exportSheet(`${fileBase(course)}-gradebook`, headings, cells);
    }

    return { visible, stage, setStage, term, setTerm, download };
}
