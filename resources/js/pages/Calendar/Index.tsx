import { Head } from '@inertiajs/react';
import { Calendar } from '@/components/calendar/Calendar';
import type { ScheduleData } from '@/types/calendar/calendar';

/** The learner's calendar desk. Recording an institutional date belongs to the staff desk, so no editor opens here. */
export default function CalendarPage(props: ScheduleData) {
    return (
        <>
            <Head title="Calendar" />
            <Calendar role="student" data={props} />
        </>
    );
}
