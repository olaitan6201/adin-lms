import { Badge } from '@/components/ui/data-display/Badge';
import type { CalendarEvent } from '@/types/calendar/calendar';

/** Read-only detail for a date already on the schedule, derived or recorded. */
export function EventDetail({ event }: { event: CalendarEvent }) {
    return (
        <>
            <Badge>{event.kind}</Badge>
            <p>
                {event.date} · {event.time} WAT
            </p>
            <p>
                {event.course} · {event.owner}
            </p>
        </>
    );
}
