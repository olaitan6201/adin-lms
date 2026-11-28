import { Calendar } from '@/components/calendar/Calendar';
import type { ScheduleData } from '@/types/calendar/calendar';

export default function AdminCalendar(props: ScheduleData) {
    return <Calendar role="admin" data={props} allowAdd={false} />;
}