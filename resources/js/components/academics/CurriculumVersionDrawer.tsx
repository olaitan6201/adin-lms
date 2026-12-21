import { useId } from 'react';
import { Link } from '@inertiajs/react';
import { CurriculumDecisionForm } from './CurriculumDecisionForm';
import { Action } from '@/components/ui/controls/Action';
import { Field, FieldLabel } from '@/components/ui/field';
import { Note } from '@/components/ui/feedback/Note';
import { Input } from '@/components/ui/input';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { RegistryTable } from './RegistryPanel';
import {
    categoryLabel,
    statusLabel,
    type CurriculumVersionCourse,
    type CurriculumVersionDetail,
} from './academicCoreTypes';

export function CurriculumVersionDrawer({ detail, close }: {
    detail: CurriculumVersionDetail;
    close: () => void;
}) {
    return (
        <Drawer
            title={`${detail.programme} · ${detail.specialisation}`}
            subtitle={`v${detail.version} · ${statusLabel[detail.status]} · ${detail.units} credit units`}
            close={close}
            footer={
                <Action onClick={close} variant="outline">
                    Close
                </Action>
            }
        >
            <div className="grid grid-cols-2 gap-3">
                <DetailField label="Programme code" value={detail.programme_code} />
                <DetailField label="Pathway code" value={detail.specialisation_code} />
                <DetailField label="Department" value={detail.department} />
                <DetailField label="Framework" value={detail.framework_revision ?? 'Not recorded'} />
                <DetailField label="Levels covered" value={detail.levels} />
                <DetailField label="Credit units" value={detail.units} />
                <DetailField label="Approved on" value={detail.approved ?? 'Not approved'} />
                <DetailField label="Approved by" value={detail.approved_by ?? '—'} />
            </div>
            <AssignedCourses courses={detail.courses} />
            <CurriculumDecisionForm status={detail.status} actions={detail.actions} />
            <Note tone="sky">
                Approved versions are kept, so this record never changes in place; a curriculum change creates a
                new version. Credit units above are the sum of the listed courses, not the units required to
                graduate.
            </Note>
        </Drawer>
    );
}

function AssignedCourses({ courses }: { courses: CurriculumVersionCourse[] }) {
    return (
        <section className="space-y-2">
            <div>
                <p className="text-[13px] font-semibold text-ink-800">{`Assigned courses (${courses.length})`}</p>
                <p className="mt-0.5 text-[12.5px] text-ink-500">
                    Courses placed in this version, with the programme level and semester that position them.
                </p>
            </div>
            {courses.length === 0 ? (
                <p className="text-[13px] text-ink-500">No courses are assigned to this version yet.</p>
            ) : (
                <RegistryTable
                    title="Assigned courses"
                    columns={['Code', 'Course', 'Level', 'Semester', 'Category', 'Units']}
                >
                    {courses.map((course) => (
                        <tr key={course.id}>
                            <td className="font-mono text-[12px] font-medium text-ink-700">{course.code}</td>
                            <td className="wrap-anywhere text-[13px] text-ink-800">
                                {course.href ? (
                                    <Link href={course.href} className="underline underline-offset-4">
                                        {course.title} · r{course.revision}
                                    </Link>
                                ) : course.title}
                            </td>
                            <td className="text-[13px] text-ink-500">{course.level ?? '—'}</td>
                            <td className="text-[13px] text-ink-500">
                                {course.semester === null ? '—' : `S${course.semester}`}
                            </td>
                            <td className="text-[13px] text-ink-500">
                                {course.category === null
                                    ? '—'
                                    : categoryLabel[course.category as keyof typeof categoryLabel]}
                            </td>
                            <td className="tnum text-[13px]">{course.credits}</td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </section>
    );
}

function DetailField({ label, value }: { label: string; value: string }) {
    const id = useId();

    return (
        <Field>
            <FieldLabel htmlFor={id}>{label}</FieldLabel>
            <Input
                id={id}
                value={value}
                readOnly
            />
        </Field>
    );
}
