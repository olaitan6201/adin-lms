import { Link } from '@inertiajs/react';
import { Badge } from '@/components/ui/data-display/Badge';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { statusLabel } from './labels';
import type { StudentRecord } from './types';

const statusTones: Record<string, string> = {
    active: 'emerald',
    suspended: 'rose',
    graduated: 'sky',
};

const columns = ['Student', 'Programme', 'Level', 'Status', 'Record'];

function StudentStanding({ status }: { status: string | null }) {
    if (!status) {
        return <span className="text-ink-500">Not recorded</span>;
    }

    return <Badge tone={statusTones[status] ?? 'slate'}>{statusLabel(status)}</Badge>;
}

function StudentIdentity({ student }: { student: StudentRecord }) {
    return (
        <>
            <strong>{student.name}</strong>
            <div className="wrap-anywhere text-xs text-ink-500">{student.matric}</div>
        </>
    );
}

function OpenRecord({ student }: { student: StudentRecord }) {
    return (
        <Link
            className="inline-flex min-h-6 items-center text-primary underline underline-offset-4"
            href={student.history_href}
            aria-label={`Academic history for ${student.name}`}
        >
            Open
        </Link>
    );
}

function StudentRow({ student }: { student: StudentRecord }) {
    return (
        <tr>
            <td>
                <StudentIdentity student={student} />
            </td>
            <td>{student.programme ?? <span className="text-ink-500">No session yet</span>}</td>
            <td>{student.level ? <Badge>{student.level}</Badge> : <span className="text-ink-500">Unplaced</span>}</td>
            <td>
                <StudentStanding status={student.status} />
            </td>
            <td>
                <OpenRecord student={student} />
            </td>
        </tr>
    );
}

function StudentCard({ student }: { student: StudentRecord }) {
    return (
        <li className="rounded-md border border-ink-100 p-4">
            <dl className="space-y-3">
                <div>
                    <dt className="sr-only">Student</dt>
                    <dd>
                        <StudentIdentity student={student} />
                    </dd>
                </div>
                <div>
                    <dt className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink-500">Programme</dt>
                    <dd className="mt-1">{student.programme ?? 'No session yet'}</dd>
                </div>
                <div>
                    <dt className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink-500">Level</dt>
                    <dd className="mt-1">{student.level ?? 'Unplaced'}</dd>
                </div>
                <div>
                    <dt className="text-[11px] font-semibold uppercase tracking-[0.12em] text-ink-500">Status</dt>
                    <dd className="mt-1">
                        <StudentStanding status={student.status} />
                    </dd>
                </div>
                <div>
                    <dt className="sr-only">Record</dt>
                    <dd>
                        <OpenRecord student={student} />
                    </dd>
                </div>
            </dl>
        </li>
    );
}

export function StudentsTab({ students, total, directoryHref }: {
    students: StudentRecord[];
    total: number;
    directoryHref: string;
}) {
    return (
        <RegistryPanel
            title="Student records"
            subtitle="Provisioned learning profiles linked to the enrolment feed"
            actions={<Badge tone="emerald">{total.toLocaleString()} total</Badge>}
            headingId="people-students"
        >
            {!students.length && <p>No student profiles have been imported yet.</p>}
            {students.length > 0 && (
                <>
                    <div className="hidden sm:block">
                        <RegistryTable title="Student records" columns={columns}>
                            {students.map((student) => (
                                <StudentRow key={student.id} student={student} />
                            ))}
                        </RegistryTable>
                    </div>
                    <ul className="space-y-3 sm:hidden">
                        {students.map((student) => (
                            <StudentCard key={student.id} student={student} />
                        ))}
                    </ul>
                    <p>
                        Roster imports, photographs and per-student history stay on the student directory.{' '}
                        <Link
                            className="text-primary underline underline-offset-4"
                            href={directoryHref}
                        >
                            Open student directory
                        </Link>
                    </p>
                </>
            )}
        </RegistryPanel>
    );
}
