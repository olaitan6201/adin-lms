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
    status_href: string;
    roles?: RoleRef[];
    access_href?: string;
};

export type RoleMatrixRow = {
    code: string;
    scope: ScopeType;
    permissions: string[];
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
    role_matrix: RoleMatrixRow[];
    permission_codes: string[];
    directory_href: string;
    provision_href: string;
    students_href: string | null;
    flash: string | null;
    flash_focus: string | null;
};