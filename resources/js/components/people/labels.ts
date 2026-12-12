const roleLabels: Record<string, string> = {
    super_admin: 'Super admin',
    institutional_admin: 'Institutional admin',
    ict_admin: 'ICT admin',
    dean: 'Dean',
    head_of_department: 'Head of department',
    lecturer: 'Lecturer',
    student: 'Student',
    examination_officer: 'Examination officer',
    quality_assurance_officer: 'Quality assurance officer',
    guardian: 'Guardian',
    registrar: 'Registrar',
};

const scopeLabels: Record<string, string> = {
    institution: 'Institution-wide',
    faculty: 'Faculty',
    department: 'Department',
    offering: 'Offering',
};

const statusLabels: Record<string, string> = {
    active: 'Active',
    provisional: 'Provisional',
    on_leave: 'On leave',
    deferred: 'Deferred',
    suspended: 'Suspended',
    withdrawn: 'Withdrawn',
    graduated: 'Graduated',
    disabled: 'Disabled',
};

function humanize(code: string): string {
    const words = code.split(/[._]/).filter(Boolean);

    return words.map((word, index) => (index === 0 ? word.charAt(0).toUpperCase() + word.slice(1) : word)).join(' ');
}

export function roleLabel(code: string): string {
    return roleLabels[code] ?? humanize(code);
}

export function scopeLabel(scope: string): string {
    return scopeLabels[scope] ?? humanize(scope);
}

export function permissionLabel(code: string): string {
    return humanize(code);
}

export function statusLabel(status: string): string {
    return statusLabels[status] ?? humanize(status);
}