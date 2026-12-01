import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { buttonVariants } from '@/components/ui/button';
import { cn } from 'cn';
import { Badge } from '@/components/ui/data-display/Badge';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { focusAfterRegistryNavigation } from '@/components/academics/registryFocus';
import { Pagination, PaginationContent, PaginationItem, PaginationNext, PaginationPrevious } from '@/components/ui/pagination';
import { InitialsAvatar } from './PersonAvatar';
import { StudentDetailsDrawer } from './StudentDetailsDrawer';
import { StatTiles } from './StudentStatTiles';
import { statusLabel } from './labels';
import { withQueryParam } from './withQueryParam';
import type { StudentDrawerRecord, StudentRecord, StudentStats } from './types';

const statusTones: Record<string, string> = {
    active: 'emerald',
    suspended: 'rose',
    graduated: 'sky',
};

const columns = ['Student', 'Programme', 'Level', 'Attendance', 'GPA', 'Status', { label: 'Actions', width: '90px' }];

function StudentIdentity({ student }: {
    student: StudentRecord;
}) {
    return (
        <div className="flex items-center gap-2.5">
            <InitialsAvatar name={student.name} />
            <div className="min-w-0">
                <p className="truncate text-[13px] font-medium text-ink-800">{student.name}</p>
                <p className="truncate font-mono text-[11px] text-ink-400">{student.matric}</p>
            </div>
        </div>
    );
}

function StudentStanding({ status }: {
    status: string | null;
}) {
    if (!status) {
        return <span className="text-ink-500">Not recorded</span>;
    }

    return <Badge tone={statusTones[status] ?? 'slate'}>{statusLabel(status)}</Badge>;
}

function StudentRow({ student, url }: {
    student: StudentRecord;
    url: string;
}) {
    return (
        <tr>
            <td>
                <StudentIdentity student={student} />
            </td>
            <td>
                <span className="text-[13px] text-ink-600">{student.programme ?? 'No session yet'}</span>
            </td>
            <td>
                {student.level
                    ? <Badge tone="slate">Level {student.level}</Badge>
                    : <span className="text-ink-500">Unplaced</span>}
            </td>
            <td>
                <span className="text-[13px] tnum">{student.attendance === null ? '-' : `${student.attendance}%`}</span>
            </td>
            <td>
                <span className="text-[13px] font-medium tnum">-</span>
            </td>
            <td>
                <StudentStanding status={student.status} />
            </td>
            <td className="text-right">
                <Link
                    className={cn(buttonVariants({ variant: 'outline', size: 'sm' }))}
                    href={withQueryParam(url, 'student', student.id)}
                    only={['student_record']}
                    preserveScroll
                    preserveState
                    aria-label={`Open record for ${student.name}`}
                >
                    Open
                </Link>
            </td>
        </tr>
    );
}

/** The students tab: roster figures, the learner table and the student record drawer. */
export function StudentsTab({ students, total, stats, studentRecord, previous, next }: {
    students: StudentRecord[];
    total: number;
    stats: StudentStats | null;
    studentRecord: StudentDrawerRecord | null;
    previous: string | null;
    next: string | null;
}) {
    const { url } = usePage<{ url: string }>();
    const [pending, setPending] = useState(false);
    const hasPages = previous !== null || next !== null;
    const start = () => setPending(true);
    const finish = () => setPending(false);
    const closeStudent = () => {
        router.visit(withQueryParam(url, 'student', null), { only: ['student_record'], preserveScroll: true, preserveState: true });
    };

    function focusHeading() {
        focusAfterRegistryNavigation('people-students');
    }

    return (
        <RegistryPanel
            title="Student records"
            subtitle="Provisioned learning profiles linked to the enrolment feed"
            headingId="people-students"
            actions={<Badge tone="emerald">{total.toLocaleString()} total</Badge>}
        >
            {stats && <StatTiles stats={stats} />}
            {!students.length && <p>No student profiles have been imported yet.</p>}
            {students.length > 0 && (
                <RegistryTable title="Student records" columns={columns}>
                    {students.map((student) => (
                        <StudentRow key={student.id} student={student} url={url} />
                    ))}
                </RegistryTable>
            )}
            {hasPages && (
                <Pagination>
                    <PaginationContent>
                        {previous && (
                            <PaginationItem>
                                <PaginationPrevious
                                    href={previous}
                                    only={['student_records', 'student_pagination']}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {next && (
                            <PaginationItem>
                                <PaginationNext
                                    href={next}
                                    only={['student_records', 'student_pagination']}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {pending && <li role="status">Loading page…</li>}
                    </PaginationContent>
                </Pagination>
            )}
            {studentRecord && (
                <StudentDetailsDrawer record={studentRecord} close={closeStudent} />
            )}
        </RegistryPanel>
    );
}
