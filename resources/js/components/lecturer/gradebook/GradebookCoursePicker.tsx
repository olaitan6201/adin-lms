import { router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Card } from '@/components/ui/layout/Card';

type Props = {
    page: string;
    lookup: string;
};

/** The landing state: the lecturer opens one of the offerings they are allocated to. */
export function GradebookCoursePicker({ page, lookup }: Props) {
    function openCourse(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        const record = encodeURIComponent(option.record ?? option.value);
        router.get(`${page}/${record}`);
    }

    return (
        <Card
            title="Course offering"
            subtitle="Only offerings you are allocated to are listed."
            bodyClassName="flex flex-wrap items-end gap-3"
        >
            <div className="min-w-0 flex-1">
                <SearchableSelect
                    href={lookup}
                    name="offering"
                    label="Find a course"
                    hint="Search by course code, course title or offering reference."
                    onSelect={openCourse}
                />
            </div>
        </Card>
    );
}
