import type { Choice } from './RecordForm';

export type AcademicStatus = 'draft' | 'reviewed' | 'approved';

export type ApprovalActions = { review: string | null; approve: string | null };

export type CourseRevision = {
    id: string;
    number: number;
    title: string;
    description: string | null;
    units: string;
    learning_outcomes: string[];
    status: AcademicStatus;
    approved_by: string | null;
    approved: string | null;
    actions: ApprovalActions;
};

type Course = Choice & { revision: CourseRevision | null; definition: CatalogueCourse };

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
    pathway: string;
    pathway_code: string;
    level: string;
    levels: string[];
    units: string;
    version: number;
    status: AcademicStatus;
    approved: string | null;
};

export type CatalogueRequirement = 'core' | 'elective' | 'general_studies';

export type CatalogueFilters = {
    q: string | null;
    level: string | null;
    semester: number | null;
    requirement: CatalogueRequirement | null;
};

export type CatalogueFilterOptions = {
    levels: string[];
    semesters: number[];
    requirements: CatalogueRequirement[];
};

export type CurriculumVersionCourse = {
    id: string;
    revision: number | null;
    href: string | null;
    code: string;
    title: string;
    level: string | null;
    semester: number | null;
    category: string | null;
    credits: string;
};

export type CurriculumVersionDetail = {
    id: string;
    programme: string;
    programme_code: string;
    specialisation: string;
    specialisation_code: string;
    department: string;
    version: number;
    status: AcademicStatus;
    framework_revision: string | null;
    approved: string | null;
    approved_by: string | null;
    levels: string;
    units: string;
    courses: CurriculumVersionCourse[];
    actions: ApprovalActions;
};

export type AcademicCoreProps = {
    links: {
        workspace: string;
        structure: string | null;
        export: string;
        legacyCatalogue: string;
        programmeOptions: string;
        specialisationOptions: string;
    };
    courses: CatalogueCourse[];
    course_total: number;
    /** Where the catalogue table sits: its links, plus the record window and page count it states. */
    course_pagination: {
        previous: string | null;
        next: string | null;
        current: number;
        last: number;
        from: number | null;
        to: number | null;
    };
    course_filters: CatalogueFilters;
    course_filter_options: CatalogueFilterOptions;
    course: Course | null;
    version: CurriculumVersionDetail | null;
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
