import { useEffect } from 'react';
import { Head, router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { OfferedTimes } from './bookings/OfferedTimes';
import { YourAsks } from './bookings/YourAsks';
import type { StudentBookingsProps } from '@/types/student/bookings';

const HEADER = 'Times your lecturers have set aside for a sit-down. Ask for a seat and the lecturer answers from their own desk; the seat stays held until they do.';
const TIMES_HEADING = 'Times you can ask for';
const FILTER_HINT = 'Search by name or staff number. The board then shows only that lecturer’s times.';

/** The chosen reference travels in the URL, so the filter survives a reload and a shared link. */
function chooseLecturer(option: ReferenceOption | null) {
    if (option === null) {
        return;
    }

    router.get(window.location.pathname, { lecturer: option.value }, { preserveScroll: true });
}

function clearLecturer() {
    router.get(window.location.pathname, {}, { preserveScroll: true });
}

/**
 * The learner's side of a lecturer's availability: the open times they are entitled to reach, and the asks
 * already sitting on them. Every count, word, tone and destination is the read model's, so a card offers an ask
 * only while `SlotBoard` would still let the request endpoint accept one, and an ask is filed as a form post
 * that the server revalidates under the slot's row lock. Nothing here is pre-disabled on a client guess.
 */
export default function Bookings({ board, flash }: StudentBookingsProps) {
    const { filter, hrefs, lookups, slots } = board;

    useEffect(() => {
        if (!flash) {
            return;
        }

        toast(flash);
        router.replaceProp('flash', null);
    }, [flash]);

    return (
        <main className="assessment-view space-y-5">
            <Head title="Book a lecturer" />
            <PageHeader
                actions={
                    <Action
                        href={hrefs.calendar}
                        icon="calendar"
                    >
                        Calendar
                    </Action>
                }
                description={HEADER}
                eyebrow="Availability"
                title="Book a lecturer"
            />
            <Card
                bodyClassName="flex flex-wrap items-end gap-3 p-5"
                subtitle="Only lecturers you may reach, and only those still offering a time."
                title="Find a lecturer"
            >
                <div className="min-w-0 flex-1">
                    <SearchableSelect
                        href={lookups.lecturers}
                        hint={FILTER_HINT}
                        initialValue={filter.lecturer ?? undefined}
                        initialLabel={filter.label ?? undefined}
                        label="Lecturer"
                        name="lecturer"
                        onSelect={chooseLecturer}
                    />
                </div>
                {filter.lecturer !== null && (
                    <Action
                        onClick={clearLecturer}
                        size="sm"
                        variant="ghost"
                    >
                        Clear
                    </Action>
                )}
                {filter.label !== null && (
                    <Badge tone="sky">{`Filtered to ${filter.label}`}</Badge>
                )}
            </Card>
            <section className="space-y-3">
                <h2 className="text-xl font-semibold tracking-tight">{TIMES_HEADING}</h2>
                <OfferedTimes
                    bookUrl={hrefs.book}
                    filtered={filter.lecturer !== null}
                    slots={slots}
                />
            </section>
            <YourAsks
                bookings={board.bookings}
                calendarHref={hrefs.calendar}
            />
            <Toaster />
        </main>
    );
}
