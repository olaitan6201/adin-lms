import { Head } from '@inertiajs/react';
import { useEffect, useRef } from 'react';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Tabs } from '@/components/ui/navigation/Tabs';
import { AccountsTab } from '@/components/people/AccountsTab';
import { RoleMatrix } from '@/components/people/RoleMatrix';
import { StudentsTab } from '@/components/people/StudentsTab';
import { Note } from '@/components/ui/feedback/Note';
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
    pagination,
    self,
    permissions,
    role_matrix,
    permission_codes,
    directory_href,
    provision_href,
    students_href,
    flash,
    flash_focus,
}: PeopleProps) {
    const flashRef = useRef<HTMLParagraphElement>(null);
    useEffect(() => {
        if (!flash) {
            return;
        }

        if (flash_focus && focusStatusTrigger(flash_focus)) {
            return;
        }

        flashRef.current?.focus();
    }, [flash, flash_focus]);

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
    const items = [
        {
            id: 'accounts',
            label: 'Accounts',
            content: (
                <AccountsTab
                    accounts={accounts}
                    q={q}
                    previous={pagination.previous}
                    next={pagination.next}
                    self={self}
                    permissions={permissions}
                    directoryHref={directory_href}
                    provisionHref={provision_href}
                />
            ),
        },
        ...(students_href
            ? [{ id: 'students', label: 'Students', content: <StudentsTab studentsHref={students_href} /> }]
            : []),
        {
            id: 'roles',
            label: 'Roles and permissions',
            content: (
                <RegistryPanel
                    title="Roles and permissions"
                    subtitle={`Read-only. ${role_matrix.length} roles · ${permission_codes.length} permissions, derived from the role catalogue.`}
                >
                    <RoleMatrix rows={role_matrix} permissionCodes={permission_codes} />
                </RegistryPanel>
            ),
        },
    ];

    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="People and roles" />
            <PageHeader
                eyebrow="Identity and authority"
                title="People and roles"
                description="Find an institutional account, inspect the roles it has been granted, and change its LMS access status."
            />
            <Tabs
                label="People sections"
                items={items}
                defaultActive="accounts"
                notice={notice}
            />
        </main>
    );
}