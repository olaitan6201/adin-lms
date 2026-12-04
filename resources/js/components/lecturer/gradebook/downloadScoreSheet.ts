import { exportSheet } from '@/lib/csv';
import type {
    LecturerGradebookCourse,
    LecturerGradebookRow,
} from '@/types/lecturer/gradebook';

function fileBase(course: LecturerGradebookCourse | null): string {
    const code = course?.code ?? 'gradebook';

    return code.toLowerCase().replace(/[^a-z0-9]+/gu, '-').replace(/^-|-$/gu, '') || 'gradebook';
}

function cells(rows: LecturerGradebookRow[]): (string | null)[][] {
    return rows.map((row) => [
        row.student,
        row.matric,
        ...row.marks.map((mark) => mark.points),
        row.total ?? '—',
        row.grade ?? '—',
        row.stageLabel,
    ]);
}

/**
 * Writes the score sheet the reader is looking at, under the header the server shares with the
 * import, so the file uploads back unchanged.
 */
export function downloadScoreSheet(
    course: LecturerGradebookCourse | null,
    headings: string[],
    rows: LecturerGradebookRow[],
    suffix = '',
): void {
    exportSheet(`${fileBase(course)}-gradebook${suffix}`, headings, cells(rows));
}
