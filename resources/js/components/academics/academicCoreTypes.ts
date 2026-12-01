import type { Choice } from './RecordForm';

export type AcademicStatus = 'draft' | 'reviewed' | 'approved';

type Course = Choice;

export type CatalogueCourse = {
    id: string;
    code: string;
    title: string | null;
    units: string | null;
    level: string | null;
    semester: number | null;
    requirement: 'core' | 'elective' | 'general_studies' | null;
    prerequisite: string | null;
    prerequisite_names: string[];
    state: AcademicStatus | null;
    description: string | null;
    learning_outcomes: string[];
};

export type CurriculumVersion = Choice & {
    code: string;
    programme: string;
    level: string;
    units: string;
    version: number;
    status: AcademicStatus;
    approved: string | null;
};

export type AcademicCoreProps = {
    links: { workspace: string; structure: string | null; export: string; legacyCatalogue: string };
    courses: CatalogueCourse[];
    course_total: number;
    course_pagination: { previous: string | null; next: string | null };
    course: Course | null;
    curricula: CurriculumVersion[];
};

export const statusLabel = {
    draft: 'Draft',
    reviewed: 'Reviewed',
    approved: 'Approved',
};

export const categoryLabel = {
    core: 'Core',
    elective: 'Elective',
    general_studies: 'General studies',
};

export const requirementLabel = {
    individual: 'Individual',
    choice: 'Choice group',
};
