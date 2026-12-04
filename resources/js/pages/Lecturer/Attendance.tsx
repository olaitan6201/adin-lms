import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { AttendanceBands } from '@/components/lecturer/attendance/AttendanceBands';
import { AttendanceReportLink } from '@/components/lecturer/attendance/AttendanceReportLink';
import { ClassRegisters } from '@/components/lecturer/attendance/ClassRegisters';
import { OfferingPicker } from '@/components/lecturer/attendance/OfferingPicker';
import { RegisterDrawer } from '@/components/lecturer/attendance/RegisterDrawer';
import { StudentHistory } from '@/components/lecturer/attendance/StudentHistory';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { BackLink } from '@/components/ui/navigation/BackLink';
import { Tabs } from '@/components/ui/navigation/Tabs';
import type {
    AttendanceRegisterRow,
    LecturerAttendancePage,
} from '@/types/lecturer/attendance';

const description = 'Take a register for your classes and keep an eye on students whose attendance is slipping.';

export default function LecturerAttendance({ desk, lookup, template, workspace }: LecturerAttendancePage) {
    const [tab, setTab] = useState('sessions');
    const [open, setOpen] = useState<AttendanceRegisterRow | null>(null);
    const target = desk === null || desk.openSessionId === null
        ? null
        : desk.registers.find((row) => row.id === desk.openSessionId) ?? null;

    function openRegister(row: AttendanceRegisterRow) {
        setOpen(row);
    }

    function closeRegister() {
        setOpen(null);
    }

    return (
        <main className="assessment-view space-y-5">
            <Head title="Attendance" />
            {workspace && <BackLink href={workspace}>Workspace</BackLink>}
            <PageHeader
                eyebrow="Attendance"
                title="Attendance"
                description={description}
                actions={
                    <>
                        <AttendanceReportLink href={desk?.report ?? null} />
                        {target === null ? (
                            <Action
                                disabled
                                icon="calendarCheck"
                                variant="primary"
                                title={desk === null
                                    ? 'Choose a course to open its register.'
                                    : 'No class is available to mark yet.'}
                            >
                                Open register
                            </Action>
                        ) : (
                            <Action
                                icon="calendarCheck"
                                variant="primary"
                                onClick={() => openRegister(target)}
                            >
                                Open register
                            </Action>
                        )}
                    </>
                }
            />
            {desk === null ? (
                <OfferingPicker lookup={lookup} template={template} />
            ) : (
                <Tabs
                    label="Attendance views"
                    active={tab}
                    onChange={setTab}
                    items={[
                        {
                            id: 'sessions',
                            label: 'Class registers',
                            count: desk.registers.length,
                            content: (
                                <div className="space-y-5">
                                    <ClassRegisters
                                        rows={desk.registers}
                                        weekCount={desk.weekCount}
                                        report={desk.report}
                                        open={openRegister}
                                    />
                                    <AttendanceBands bands={desk.bands} below={desk.below} />
                                </div>
                            ),
                        },
                        {
                            id: 'students',
                            label: 'Per-student history',
                            content: (
                                <StudentHistory
                                    learners={desk.learners}
                                    sessionCount={desk.sessionCount}
                                />
                            ),
                        },
                    ]}
                />
            )}
            {open !== null && (
                <RegisterDrawer
                    key={open.id}
                    row={open}
                    close={closeRegister}
                />
            )}
        </main>
    );
}
