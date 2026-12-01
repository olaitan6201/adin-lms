import { Head, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { CourseCatalogue } from '@/components/academics/CourseCatalogue';
import { CurriculumVersions } from '@/components/academics/CurriculumVersions';
import {
    requestedSection,
    type Section,
} from '@/components/academics/academicCoreLocation';
import type { AcademicCoreProps } from '@/components/academics/academicCoreTypes';
import { Icon } from '@/components/icons/Icon';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Sections } from '@/components/ui/navigation/Sections';

export default function AcademicCore(props: AcademicCoreProps) {
    const { links, course } = props;
    const page = usePage();
    const [section, setSection] = useState<Section>(() => requestedSection(page.url));

    const items = [
        {
            id: 'catalogue' as const,
            label: 'Course catalogue',
            count: props.course_total,
            panel: (
                <CourseCatalogue
                    courses={props.courses}
                    course={course}
                    course_total={props.course_total}
                    course_pagination={props.course_pagination}
                    course_filters={props.course_filters}
                    course_filter_options={props.course_filter_options}
                    links={links}
                />
            ),
        },
        {
            id: 'versions' as const,
            label: 'Curriculum versions',
            count: props.curricula.length,
            panel: (
                <CurriculumVersions
                    curricula={props.curricula}
                    version={props.version}
                    links={links}
                />
            ),
        },
    ];

    return (
        <main className="registry-desk min-w-0">
            <Head title="Curriculum catalogue" />
            <PageHeader
                eyebrow="Curriculum and catalogue"
                title="Curriculum catalogue"
                description="Course definitions and programme versions, with credit units, level placement and approval evidence."
                actions={
                    <a
                        className="btn btn-outline"
                        download
                        href={links.export}
                    >
                        <Icon
                            className="h-4 w-4"
                            name="download"
                        />
                        <span>Export curriculum</span>
                    </a>
                }
            />
            <Sections
                items={items}
                active={section}
                change={setSection}
            />
        </main>
    );
}
