import { router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';

interface PickerProps {
    lookup: string;
    template: string;
}

/** The self-open landing: choose an allocated offering, then the same desk the rail opens. */
export function OfferingPicker({ lookup, template }: PickerProps) {
    function open(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        const record = encodeURIComponent(option.record ?? option.value);
        router.get(template.replace('{offering}', record), {}, { preserveScroll: true });
    }

    return (
        <>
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
                        onSelect={open}
                    />
                </div>
            </Card>
            <Note>
                Choose a course offering to take its registers and read per-student attendance history.
                The rail picker opens the same desk from anywhere in the portal.
            </Note>
        </>
    );
}
