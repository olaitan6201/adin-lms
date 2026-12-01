type AcademicUnit = { id: string; code: string; name: string };

export type Faculty = AcademicUnit & { dean_names: string[] };
export type Department = AcademicUnit & {
    faculty_id: string;
    hod_names: string[];
    programme_count: number;
    active_lecturer_count: number;
    active_imported_student_count: number | null;
};
export type Programme = AcademicUnit & { department_id: string; units: string | null };
export type Session = { id: string; label: string; starts_on: string; ends_on: string };
export type Semester = Omit<Session, 'label'> & { position: number; session_id: string };
export type SharedProgramme = AcademicUnit;
/** The level badges the merged Programme card carries onto a row of the same code. */
export type SharedProgrammeLevel = {
    id: string;
    label: string;
    academic_programme_id: string;
};

type Records = {
    faculties: Faculty[];
    departments: Department[];
    programmes: Programme[];
    levels: { id: string; label: string }[];
    sessions: Session[];
    semesters: Semester[];
};

export type StructureProps = Records & {
    register: { programmes: SharedProgramme[]; levels: SharedProgrammeLevel[] };
    actions: { sessions: string };
    student_count_session: Pick<Session, 'id' | 'label'> | null;
    health: {
        departments_with_active_hod: number;
        programmes_with_approved_curriculum: number;
    };
};

/** The desk edits a session window only; every other record is corrected upstream. */
export type Selection = { kind: 'sessions'; record?: Session };
