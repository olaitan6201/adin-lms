import { Head, router, usePage } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { CourseCatalogue } from '@/components/academics/CourseCatalogue';
import { CurriculumAdoptions } from '@/components/academics/CurriculumAdoptions';
import { CurriculumVersions } from '@/components/academics/CurriculumVersions';
import { MappingDrawer } from '@/components/academics/MappingDrawer';
import { OutcomeMappingPanel } from '@/components/academics/OutcomeMappingPanel';
import { PathwayCurriculumRegister } from '@/components/academics/PathwayCurriculumRegister';
import {
    requestedDrawer,
    requestedSection,
    type Section,
} from '@/components/academics/academicCoreLocation';
import type { AcademicCoreProps } from '@/components/academics/academicCoreTypes';
import { Action } from '@/components/ui/controls/Action';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Sections } from '@/components/ui/navigation/Sections';

export default function AcademicCore(props: AcademicCoreProps) {
    const { edit, approve, links, actions, course, curriculum, flash } = props;
    const page = usePage();
    const [section, setSection] = useState<Section>(() => requestedSection(page.url));
    const [mappingOpen, setMappingOpen] = useState(() => requestedDrawer(page.url));

    useEffect(() => {
        if (!flash) {
            return;
        }

        toast(flash);
        router.replaceProp('flash', null);
    }, [flash]);

    const items = [
        {
            id: 'catalogue' as const,
            label: 'Course catalogue',
            count: props.courses.length,
            panel: (
                <CourseCatalogue
                    workspace={links.workspace}
                    courses={props.courses}
                    course={course}
                    departments={props.departments}
                    levels={props.levels}
                    curriculum={curriculum}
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
                    edit={edit}
                    actions={actions}
                />
            ),
        },
    ];

    function openVersionRegister() {
        setSection('versions');
    }

    function closeMapping() {
        setMappingOpen(false);
        const query: Record<string, string> = { section };
        if (curriculum) {
            query.curriculum = curriculum.id;
        }
        router.get(links.workspace, query, { preserveScroll: true, preserveState: true, replace: true });
    }

    return (
        <main className="registry-desk min-w-0">
            <Head title="Curriculum catalogue" />
            <PageHeader
                eyebrow="Curriculum and catalogue"
                title="Curriculum catalogue"
                description="Course definitions, programme versions and the outcome mapping that QA reports against."
                actions={
                    <>
                        <Action
                            disabled
                            icon="download"
                            variant="outline"
                        >
                            Export curriculum
                        </Action>
                        <Action
                            icon="plus"
                            variant="primary"
                            onClick={openVersionRegister}
                        >
                            New curriculum version
                        </Action>
                    </>
                }
            />
            <Sections
                items={items}
                active={section}
                change={setSection}
            />
            {curriculum !== null && mappingOpen && (
                <MappingDrawer
                    curriculum={curriculum}
                    workspace={links.workspace}
                    close={closeMapping}
                />
            )}
            <Toaster />
        </main>
    );
}
