import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type {
    CourseDeskData,
    CourseDeskRoutes,
    CourseModule,
    CoursePolicy,
    CourseRecordData,
} from '@/types/registry/course';
import { CourseOverview } from './CourseOverview';
import { CoursePlan } from './CoursePlan';

function courseLabel(course: CourseRecordData): string {
    return course.definition === null ? course.code : `${course.code} · ${course.definition.title}`;
}

function CourseActions({ routes }: { routes: CourseDeskRoutes }) {
    if (routes.revision === null) {
        return null;
    }

    return (
        <Action href={routes.revision}>
            Course revisions in academic core
        </Action>
    );
}

function CourseBody({
    course,
    structure,
    policy,
    content,
    qa,
}: {
    course: CourseRecordData;
    structure: CourseModule[];
    policy: CoursePolicy | null;
    content: string | null;
    qa: string | null;
}) {
    const definition = course.definition;

    if (definition === null) {
        return null;
    }

    return (
        <>
            <CourseOverview
                definition={definition}
                department={course.department}
                listedAt={course.listedAt}
                listings={course.listings}
                prerequisites={course.prerequisites}
            />
            <CoursePlan
                outcomes={course.outcomes}
                structure={structure}
                policy={policy}
                content={content}
                qa={qa}
            />
        </>
    );
}

export function CourseRecord({ course, structure, policy, routes }: CourseDeskData) {
    return (
        <main className="registry-desk min-w-0 space-y-5">
            <PageHeader
                eyebrow="Academic"
                title={courseLabel(course)}
                description="The catalogue record a student, a lecturer and a reviewer all read from the same source."
                actions={<CourseActions routes={routes} />}
            />
            {course.definition === null && (
                <Note amber>
                    {course.code} has no curriculum listing, so there is no title, outline, outcome mapping or offering
                    to read. List the course in a curriculum version in the academic core register.
                </Note>
            )}
            {course.definition !== null && (
                <>
                    <Note>
                        The overview, outline and outcome mapping shown here are the catalogue source a student reads.
                        Any change starts a new draft and requires re-approval before it reaches students.
                    </Note>
                    <CourseBody
                        course={course}
                        structure={structure}
                        policy={policy}
                        content={routes.content}
                        qa={routes.qa}
                    />
                </>
            )}
        </main>
    );
}
