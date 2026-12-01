import { Link, router, usePage } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { buttonVariants } from '@/components/ui/button';
import { cn } from 'cn';
import { Badge } from '@/components/ui/data-display/Badge';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { InitialsAvatar } from './PersonAvatar';
import { StudentDetailsDrawer } from './StudentDetailsDrawer';
import { statusLabel } from './labels';
import { withQueryParam } from './withQueryParam';
import type { StudentDrawerRecord, StudentRecord, StudentStats } from './types';

const statusTones: Record<string, string> = {
    active: 'emerald',
    suspended: 'rose',
    graduated: 'sky',
};

const columns = ['Student', 'Programme', 'Level', 'Attendance', 'GPA', 'Status', { label: 'Actions', width: '90px' }];

function StatTile({ label, value, detail }: {
    label: string;
    value: string;
    detail: string;
}) {
    return (
        <div className="rounded-xl border border-ink-100 bg-ink-50/60 p-3.5">
            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">{label}</p>
            <p className="mt-1 text-[13px] font-medium text-ink-800">{value}</p>
            <p className="mt-0.5 text-xs text-ink-500">{detail}</p>
        </div>
    );
}

function StatTiles({ stats }: {
    stats: StudentStats;
}) {
    return (
        <div className="grid grid-cols-1 gap-3 sm:grid-cols-3">
            <StatTile
                label="Last import"
                value={stats.import?.when ?? 'No import recorded'}
                detail={stats.import?.detail ?? 'The roster feed has not reconciled yet.'}
            />
            <StatTile
                label="Pending activation"
                value={`${stats.unlinked.toLocaleString()} students`}
                detail="Portal account not yet linked."
            />
            <StatTile
                label="Attendance alerts"
                value={`${stats.alerts.toLocaleString()} below 50%`}
                detail="HOD escalation recommended."
            />
        </div>
    );
}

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
export function StudentsTab({ students, total, stats, studentRecord, directoryHref }: {
    students: StudentRecord[];
    total: number;
    stats: StudentStats | null;
    studentRecord: StudentDrawerRecord | null;
    directoryHref: string;
}) {
    const { url } = usePage<{ url: string }>();
    const closeStudent = () => {
        router.visit(withQueryParam(url, 'student', null), { only: ['student_record'], preserveScroll: true, preserveState: true });
    };

    return (
        <RegistryPanel
            title="Student records"
            subtitle="Provisioned learning profiles linked to the enrolment feed"
            headingId="people-students"
            actions={(
                <div className="flex items-center gap-2">
                    <Badge tone="emerald">{total.toLocaleString()} total</Badge>
                    <Action
                        icon="upload"
                        variant="primary"
                        size="sm"
                        href={directoryHref}
                    >
                        Import roster
                    </Action>
                </div>
            )}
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
            {studentRecord && (
                <StudentDetailsDrawer record={studentRecord} close={closeStudent} />
            )}
        </RegistryPanel>
    );
}
