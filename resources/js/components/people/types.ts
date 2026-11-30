export type AccountStatus = 'active' | 'suspended' | 'disabled';

export type ScopeType = 'institution' | 'faculty' | 'department' | 'offering';

export type RoleRef = {
    code: string;
    scope: ScopeType;
};

export type AccountSummary = {
    id: string;
    full_name: string;
    email: string;
    status: AccountStatus;
    privileged: boolean;
    unit: string | null;
    mfa: boolean;
    last_active: string;
    status_href: string;
    roles?: RoleRef[];
    access_href?: string;
};

export type RoleMatrixRow = {
    code: string;
    scope: ScopeType;
    permissions: string[];
};

export type RoleRegisterRow = {
    code: string;
    scope: ScopeType;
    users: number;
    mfa: boolean;
};

export type StudentRecord = {
    id: string;
    name: string;
    matric: string;
    programme: string | null;
    level: string | null;
    status: string | null;
    history_href: string;
};

export type PeopleCounts = {
    accounts: number;
    students: number | null;
    roles: number;
};

export type PeoplePermissions = {
    provision: boolean;
    inspect_roles: boolean;
    change_status: boolean;
    students: boolean;
};

export type PeopleProps = {
    accounts: AccountSummary[];
    q: string;
    pagination: {
        previous: string | null;
        next: string | null;
    };
    self: string;
    permissions: PeoplePermissions;
    counts: PeopleCounts;
    student_records: StudentRecord[];
    role_matrix: RoleMatrixRow[];
    role_register: RoleRegisterRow[];
    permission_codes: string[];
    directory_href: string;
    provision_href: string;
    students_href: string | null;
    sessions_href: string | null;
    flash: string | null;
    flash_focus: string | null;
};
