import { router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';

export default function CourseAssignmentsPicker({
    lookup,
    template,
}: {
    lookup: string;
    template: string;
}) {
    function open(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        const record = encodeURIComponent(option.record ?? option.value);
        router.visit(template.replace('OFFERING', record));
    }

    return (
        <main className="space-y-5">
            <PageHeader
                eyebrow="Assessment"
                title="Assignments and marking"
                description="Choose a course to open its assignments, marking queue and submission rules."
            />
            <Card
                title="Choose a course"
                subtitle="Type at least two characters, then choose the offering to open."
            >
                <SearchableSelect
                    href={lookup}
                    name="offering"
                    label="Course offering"
                    onSelect={open}
                />
            </Card>
        </main>
    );
}
