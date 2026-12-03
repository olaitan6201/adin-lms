import { Head } from '@inertiajs/react';
import { CourseRecord } from '@/components/registry/course/CourseRecord';
import type { CourseDeskData } from '@/types/registry/course';

export default function Course(props: CourseDeskData) {
    return (
        <>
            <Head title="Course overview" />
            <CourseRecord {...props} />
        </>
    );
}
