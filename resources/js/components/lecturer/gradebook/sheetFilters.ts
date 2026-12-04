import type { LecturerGradebookRow, LecturerGradebookStage } from '@/types/lecturer/gradebook';

export function matchesStage(row: LecturerGradebookRow, stage: LecturerGradebookStage | ''): boolean {
    return stage === '' || row.stage === stage;
}

export function matchesTerm(row: LecturerGradebookRow, term: string): boolean {
    const needle = term.trim().toLowerCase();

    return (
        needle === ''
        || row.student.toLowerCase().includes(needle)
        || row.matric.toLowerCase().includes(needle)
    );
}
