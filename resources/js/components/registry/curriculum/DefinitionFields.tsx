import { Field } from '@/components/registry/Desk';
import { Note } from '@/components/ui/feedback/Note';
import type { CourseDefinition } from '@/types/registry/curriculum';

export function DefinitionFields({
    course,
    courses,
    prerequisite,
    selectedCourse,
    accountingOutcomes,
}: {
    course?: CourseDefinition;
    courses: CourseDefinition[];
    prerequisite: {
        code: string;
        title: string;
    };
    selectedCourse: { definition: { code: string } };
    accountingOutcomes: string[];
}) {
    return (
        <>
            <div className="grid grid-cols-2 gap-3">
                <Field
                    label="Course code"
                    value={course?.code}
                    readOnly={!!course}
                    required
                />
                <Field
                    label="Credit units"
                    type="number"
                    value={course?.units ?? 3}
                    required
                />
                <Field
                    label="Level"
                    value={course?.level}
                    options={
                        course
                            ? Array.from(new Set([String(course.level), '200']))
                            : ['100', '200', '300', '400', '500']
                    }
                />
                <Field
                    label="Semester"
                    value={`Semester ${course?.semester ?? 1}`}
                    options={['Semester 1', 'Semester 2']}
                />
            </div>
            {!course && <Field label="Course title" required />}
            <Field label="Description" type="textarea" value={course?.description} />
            <Field
                label="Prerequisites"
                value={course?.prereq === prerequisite.code ? prerequisite.title : course?.prereq}
                options={
                    course
                        ? [...new Set([course.prereq === prerequisite.code ? prerequisite.title : course.prereq, 'None'])]
                        : ['None', ...new Set(courses.map((record) => record.code))]
                }
            />
            {course?.code === selectedCourse.definition.code && (
                <section className="rounded-xl border border-ink-100 p-4">
                    <p className="text-[13px] font-semibold text-ink-800">Learning outcomes</p>
                    <ul className="mt-2 space-y-1.5">
                        {accountingOutcomes.map((text) => (
                            <li key={text} className="flex gap-2 text-[13px] text-ink-600">
                                <span className="mt-1.5 h-1.5 w-1.5 shrink-0 rounded-full bg-brand-500" />
                                {text}
                            </li>
                        ))}
                    </ul>
                </section>
            )}
            <Note>
                Editing an approved or published definition creates a separate draft. Existing offerings and results
                keep their original version. Sample drafts stay in this browser tab after reload.
            </Note>
        </>
    );
}
