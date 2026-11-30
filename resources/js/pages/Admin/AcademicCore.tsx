import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { CourseRegister } from '@/components/academics/CourseRegister';
import { CurriculumAdoptions } from '@/components/academics/CurriculumAdoptions';
import { CurriculumVersions } from '@/components/academics/CurriculumVersions';
import { OutcomeMappingPanel } from '@/components/academics/OutcomeMappingPanel';
import { PathwayCurriculumRegister } from '@/components/academics/PathwayCurriculumRegister';
import type { AcademicCoreProps } from '@/components/academics/academicCoreTypes';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Sections } from '@/components/ui/navigation/Sections';

const sections = ['catalogue', 'versions', 'mapping'] as const;

type Section = (typeof sections)[number];

export default function AcademicCore(props: AcademicCoreProps) {
    const { edit, approve, links, actions, course, curriculum } = props;
    const page = usePage();
    const [section, setSection] = useState<Section>(() => requestedSection(page.url));
    const items = [
        {
            id: 'catalogue' as const,
            label: 'Course catalogue',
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
            id: 'versions' as const,
            label: 'Programme versions',
            count: props.curricula.length,
            panel: (
                <>
                    <CurriculumVersions
                        curricula={props.curricula}
                        workspace={links.workspace}
                        selected={curriculum?.id}
                    />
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
                    <CurriculumAdoptions
                        curriculum={curriculum}
                        sessions={props.sessions}
                        cohorts={props.cohorts}
                        edit={edit}
                        approve={approve}
                        actions={actions}
                    />
                </>
            ),
        },
        {
            id: 'mapping' as const,
            label: 'Outcome mapping',
            panel: (
                <OutcomeMappingPanel
                    curriculum={curriculum}
                    curricula={props.curricula}
                    workspace={links.workspace}
                    edit={edit}
                    actions={actions}
                />
            ),
        },
    ];

    function openVersionRegister() {
        setSection('versions');
    }

    return (
        <main className="registry-desk min-w-0">
            <Head title="Curriculum catalogue" />
            <PageHeader
                eyebrow="Curriculum and catalogue"
                title="Curriculum catalogue"
                description="Course definitions, programme versions and the outcome mapping that QA reports against."
                actions={
                    <Action
                        icon="plus"
                        variant="primary"
                        onClick={openVersionRegister}
                    >
                        New curriculum version
                    </Action>
                }
            />
            <div className="space-y-2">
                {!edit && !approve && <Note>You have read-only access to this register.</Note>}
                <Note>
                    No export is published from this register, so neither the curriculum list nor the outcome matrix can
                    be downloaded here. The prototype draws an export control on this page; the store behind it does not
                    exist yet, so the control is left off rather than wired to a download that cannot be produced.
                </Note>
            </div>
            <Sections items={items} active={section} change={setSection} />
        </main>
    );
}

/**
 * A deep link such as ?section=mapping opens that tab; otherwise the prototype default.
 */
function requestedSection(url: string): Section {
    const query = url.slice(url.indexOf('?') + 1);
    const requested = new URLSearchParams(query).get('section');

    return sections.find((id) => id === requested) ?? 'catalogue';
}
