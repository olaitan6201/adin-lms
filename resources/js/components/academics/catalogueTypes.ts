import type { ApprovalActions } from './academicCoreTypes';
import type { Choice } from './RecordForm';
import type { CurriculumStatus } from './workflow';

/**
 * The authoring doors published for the selected version, each one null when the gate withholds it.
 *
 * These track the route middleware rather than the version's status: a door the version has outgrown stays
 * reachable so the desk can show the refusal the service gives.
 */
export type Authoring = {
    entries: string | null;
    programmeOutcomes: string | null;
    mappings: string | null;
    courseOptions: string | null;
    fork: string | null;
};

type Version = {
    id: string;
    version: number;
    status: CurriculumStatus;
    framework_revision: string | null;
    approved_at: string | null;
    approved_by: string | null;
    actions: ApprovalActions;
    authoring: Authoring;
    detail: string | null;
    pathway: { programme: string; specialization: string } | null;
};

export type Entry = {
    id: string;
    course_id: string;
    code: string;
    title: string;
    credits: string;
    outline: string;
    compulsory: boolean;
    description: string;
    semester_position: number;
    level_id: string;
    doors: { update: string | null; courseOutcomes: string | null };
};

export type Outcome = {
    id: string;
    statement: string;
    curriculum_course_id?: string;
    doors: { update: string | null };
};

export type Mapping = {
    id: string;
    course_outcome_id: string;
    programme_outcome_id: string;
    doors: { destroy: string | null };
};

export type CatalogueProps = {
    approverName: string | null;
    versions: (Pick<Version, 'id' | 'version' | 'status'> & Choice)[];
    version: Version | null;
    entries: Entry[];
    levels: Choice[];
    courseOutcomes: Outcome[];
    programmeOutcomes: Outcome[];
    mappings: Mapping[];
    prerequisites: {
        curriculum_course_id: string;
        required_course_id: string;
    }[];
};
