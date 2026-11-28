import { Head } from '@inertiajs/react';
import { useState } from 'react';
import { CourseRegister } from '@/components/academics/CourseRegister';
import { CurriculumAdoptions } from '@/components/academics/CurriculumAdoptions';
import { PathwayCurriculumRegister } from '@/components/academics/PathwayCurriculumRegister';
import type { AcademicCoreProps } from '@/components/academics/academicCoreTypes';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Sections } from '@/components/ui/navigation/Sections';

export default function AcademicCore(props: AcademicCoreProps) {
    const { edit, approve, links, actions, course, curriculum } = props;
    const [section, setSection] = useState('course-register');
    const items = [
        {
            id: 'course-register',
            label: 'Course register',
            count: props.courses.length,
            panel: (
                <CourseRegister
                    workspace={links.workspace}
                    other={curriculum?.id}
                    course={course}
                    courses={props.courses}
                    departments={props.departments}
                    edit={edit}
                    approve={approve}
                    actions={actions}
                />
            ),
        },
        {
            id: 'pathway-curriculum',
            label: 'Pathway curriculum',
            count: props.curricula.length,
            panel: (
                <PathwayCurriculumRegister
                    workspace={links.workspace}
                    other={course?.id}
                    curriculum={curriculum}
                    curricula={props.curricula}
                    pathways={props.pathways}
                    edit={edit}
                    approve={approve}
                    actions={actions}
                />
            ),
        },
        {
            id: 'cohorts-and-adoption',
            label: 'Cohorts and adoption',
            panel: (
                <CurriculumAdoptions
                    curriculum={curriculum}
                    sessions={props.sessions}
                    cohorts={props.cohorts}
                    edit={edit}
                    approve={approve}
                    actions={actions}
                />
            ),
        },
    ];

    return (
        <main className="registry-desk min-w-0">
            <Head title="Academic core" />
            <PageHeader
                eyebrow="Curriculum and catalogue"
                title="Academic core"
                description="Course revisions, pathway curricula and decisions to adopt approved versions."
                actions={
                    <>
                        {links.structure && <Action href={links.structure}>Academic structure</Action>}
                        <Action href={links.legacyCatalogue}>Legacy catalogue</Action>
                    </>
                }
            />
            {!edit && !approve && <Note>You have read-only access to this register.</Note>}
            <Sections items={items} active={section} change={setSection} />
        </main>
    );
}
