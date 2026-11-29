import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type {
    CourseDeskData,
    CourseDeskRoutes,
    CourseModule,
    CoursePolicy,
    CourseRecordData,
} from '@/types/registry/course';
import { CourseOverview } from './CourseOverview';
import { CoursePlan } from './CoursePlan';
import { CourseDeliveryRecord } from './CourseDeliveryRecord';

function pickerLabel(course: CourseRecordData): string {
    return course.definition === null ? course.code : `${course.code} · ${course.definition.title}`;
}

function CourseActions({ course, routes }: { course: CourseRecordData | null; routes: CourseDeskRoutes }) {
    if (course === null) {
        return null;
    }

    return (
        <>
            {routes.revision !== null && (
                <Action href={routes.revision}>
                    Course revisions in academic core
                </Action>
            )}
            {routes.curriculum !== null && (
                <Action variant="primary" icon="edit" href={routes.curriculum}>
                    Edit listing in academic core
                </Action>
            )}
        </>
    );
}

function CourseBody({
    course,
    structure,
    policy,
    mapping,
}: {
    course: CourseRecordData;
    structure: CourseModule[];
    policy: CoursePolicy | null;
    mapping: string | null;
}) {
    const definition = course.definition;

    if (definition === null) {
        return null;
    }

    return (
        <>
            <CourseOverview
                definition={definition}
                code={course.code}
                department={course.department}
                listedAt={course.listedAt}
                listings={course.listings}
                prerequisites={course.prerequisites}
            />
            <CoursePlan
                outcomes={course.outcomes}
                structure={structure}
                policy={policy}
                mapping={mapping}
            />
            <CourseDeliveryRecord offerings={course.offerings} />
        </>
    );
}

export function CourseRecord({ course, structure, policy, routes }: CourseDeskData) {
    function showCourse(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        router.get(routes.page, { course: option.value }, { preserveScroll: true });
    }

    function clearCourse() {
        router.get(routes.page, {}, { preserveScroll: true });
    }

    return (
        <main className="registry-desk min-w-0">
            <PageHeader
                eyebrow="Academic"
                title={course === null ? 'Course record' : pickerLabel(course)}
                description="The catalogue record a student, a lecturer and a reviewer all read from the same source."
                actions={<CourseActions course={course} routes={routes} />}
            />
            <Card
                title="Catalogue course"
                subtitle="A course carries no title of its own: the curriculum listing supplies it."
                bodyClassName="flex flex-wrap items-end gap-3"
            >
                <div className="min-w-0 flex-1">
                    <SearchableSelect
                        href={routes.courses}
                        name="course"
                        label="Find a course"
                        hint="Search by course code or by the title a curriculum listing gives it."
                        initialValue={course?.id}
                        initialLabel={course === null ? undefined : pickerLabel(course)}
                        onSelect={showCourse}
                    />
                </div>
                {course !== null && (
                    <Action size="sm" variant="ghost" onClick={clearCourse}>
                        Clear
                    </Action>
                )}
            </Card>
            {course === null && (
                <Note>
                    Choose a course to read the listing it holds, the outcomes and programme mapping it carries, the
                    lesson sequence its offerings publish and the assessment plan those offerings are marked against.
                    Nothing is edited here: course identities, revisions and curriculum listings are approved in the
                    academic core register.
                </Note>
            )}
            {course !== null && course.definition === null && (
                <Note amber>
                    {course.code} has no curriculum listing, so there is no title, outline, outcome mapping or offering
                    to read. List the course in a curriculum version in the academic core register.
                </Note>
            )}
            {course !== null && course.definition !== null && (
                <CourseBody
                    course={course}
                    structure={structure}
                    policy={policy}
                    mapping={routes.curriculum}
                />
            )}
        </main>
    );
}
