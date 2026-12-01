import { Head } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Tabs } from '@/components/ui/navigation/Tabs';
import { Note } from '@/components/ui/feedback/Note';
import { AccountsTab } from '@/components/people/AccountsTab';
import { PeopleHeaderActions } from '@/components/people/PeopleHeaderActions';
import { RoleMatrix } from '@/components/people/RoleMatrix';
import { RoleRegister } from '@/components/people/RoleRegister';
import { StudentsTab } from '@/components/people/StudentsTab';
import type { PeopleProps } from '@/components/people/types';

function focusStatusTrigger(accountId: string): boolean {
    const triggers = document.querySelectorAll<HTMLElement>('[data-status-trigger]');
    for (const trigger of triggers) {
        if (trigger.dataset.statusTrigger !== accountId) {
            continue;
        }

        if (trigger.getClientRects().length === 0) {
            continue;
        }

        trigger.focus();

        return true;
    }

    return false;
}

export default function People({
    accounts,
    q,
    filters,
    pagination,
    self,
    permissions,
    counts,
    student_records: students,
    student_stats: studentStats,
    student_record: studentRecord,
    role_matrix: roleMatrix,
    role_register: roleRegister,
    permission_codes: permissionCodes,
    directory_href: directoryHref,
    export_href: exportHref,
    provision_href: provisionHref,
    students_href: studentsHref,
    sessions_href: sessionsHref,
    idle_minutes: idleMinutes,
    access,
    flash,
    flash_focus: flashFocus,
}: PeopleProps) {
    const flashRef = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (!flash) {
            return;
        }

        if (flashFocus && focusStatusTrigger(flashFocus)) {
            return;
        }

        flashRef.current?.focus();
    }, [flash, flashFocus]);

    const notice = flash ? (
        <Note
            ref={flashRef}
            role="status"
            aria-live="polite"
            tabIndex={-1}
            tone="emerald"
        >
            {flash}
        </Note>
    ) : undefined;
    const header = (
        <PeopleHeaderActions
            provisionHref={provisionHref}
            sessionsHref={sessionsHref}
            canProvision={permissions.provision}
        />
    );
    const items = [
        {
            id: 'staff',
            label: 'Staff and administrators',
            count: counts.accounts,
            content: (
                <AccountsTab
                    accounts={accounts}
                    q={q}
                    filters={filters}
                    previous={pagination.previous}
                    next={pagination.next}
                    self={self}
                    permissions={permissions}
                    directoryHref={directoryHref}
                    provisionHref={provisionHref}
                    exportHref={exportHref}
                    roleRegister={roleRegister}
                    access={access}
                    idleMinutes={idleMinutes}
                />
            ),
        },
        ...(studentsHref
            ? [{
                id: 'students',
                label: 'Students',
                count: counts.students ?? 0,
                content: (
                    <StudentsTab
                        students={students}
                        total={counts.students ?? 0}
                        stats={studentStats}
                        studentRecord={studentRecord}
                        directoryHref={studentsHref}
                    />
                ),
            }]
            : []),
        {
            id: 'roles',
            label: 'Roles and permissions',
            count: counts.roles,
            content: (
                <div className="space-y-5">
                    <RegistryPanel
                        title="Role register"
                        subtitle="Every role carries an explicit scope and module entitlement"
                    >
                        <RoleRegister roles={roleRegister} />
                    </RegistryPanel>
                    <RegistryPanel
                        title="Permission matrix"
                        subtitle="Read as: full access, named scope, or no access"
                    >
                        <RoleMatrix rows={roleMatrix} permissionCodes={permissionCodes} />
                    </RegistryPanel>
                </div>
            ),
        },
    ];

    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="People and roles" />
            <PageHeader
                eyebrow="Identity and authority"
                title="People and roles"
                description="Staff, student profiles and the permissions that decide who can see and change what."
                actions={header}
            />
            <Tabs
                label="People sections"
                items={items}
                defaultActive="staff"
                notice={notice}
            />
        </main>
    );
}
