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
    identifier: string;
    staff_id: string | null;
    mfa: boolean;
    last_active: string;
    idle_minutes: number | null;
    status_href: string;
    roles?: RoleRef[];
};

export type AccessGrant = {
    id: string;
    revoke_href: string;
    role: string;
    scope: string;
    permissions: string[];
};

export type AccountSession = {
    id: string;
    seen: string;
    expires: string;
    current: boolean;
    revoke_href: string;
};

export type AccessDetails = {
    account: {
        id: string;
        full_name: string;
        email: string;
        idle_minutes: number | null;
    };
    summary: AccountSummary;
    editable: boolean;
    roles: {
        code: string;
        scope: string;
    }[];
    grants: AccessGrant[];
    sessions: AccountSession[];
    session_count: number;
    grants_href: string;
    record_href: string;
    reference_hrefs: Record<string, string> | null;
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
    modules: string;
    mfa: boolean;
};

export type StudentRecord = {
    id: string;
    name: string;
    matric: string;
    programme: string | null;
    level: string | null;
    attendance: number | null;
    status: string | null;
    history_href: string;
};

export type StudentStats = {
    import: {
        when: string;
        detail: string;
    } | null;
    unlinked: number;
    alerts: number;
};

export type StudentDrawerRecord = {
    student: {
        id: string;
        matric_number: string;
        source_name: string;
        source_email: string | null;
        status: string | null;
        history_href: string;
    };
    sessions: {
        session: string;
        programme: string;
        department: string;
        faculty: string;
        level: string;
    }[];
    records: {
        id: string;
        status: string;
        external_offering_id: string;
        title: string | null;
        result: {
            grade: string;
            total_percent: string;
        } | null;
    }[];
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
    revoke_sessions: boolean;
};

/** One register page on this desk: the records it holds, its place in the run, and the links that move it. */
export type PeoplePager = {
    previous: string | null;
    next: string | null;
    current: number;
    last: number;
    from: number | null;
    to: number | null;
    total: number;
};

export type PendingInvitation = {
    id: string;
    email: string;
    full_name: string;
    role: string;
    status: 'pending' | 'expired';
    expires_at: string;
    resend_href: string;
};

export type PeopleProps = {
    accounts: AccountSummary[];
    invitations: PendingInvitation[];
    q: string;
    filters: {
        status: string | null;
        role: string | null;
    };
    pagination: PeoplePager;
    student_pagination: PeoplePager;
    self: string;
    permissions: PeoplePermissions;
    counts: PeopleCounts;
    student_records: StudentRecord[];
    student_stats: StudentStats | null;
    student_record: StudentDrawerRecord | null;
    role_matrix: RoleMatrixRow[];
    role_register: RoleRegisterRow[];
    permission_codes: string[];
    directory_href: string;
    export_href: string;
    invite_href: string;
    reference_hrefs: Record<string, string>;
    students_href: string | null;
    idle_minutes: number;
    access: AccessDetails | null;
    flash: string | null;
    flash_focus: string | null;
};
