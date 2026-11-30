import RecordForm, { field, type Field } from '@/components/academics/RecordForm';
import type { ScheduleData } from '@/types/calendar/calendar';

type EditorProps = {
    action: string;
    kinds: ScheduleData['kinds'];
    defaultDate: string;
    defaultTime: string;
    referenceHref: string;
    onRecorded: () => void;
};

/**
 * Records an institutional date through the calendar desk create endpoint.
 * The desk is the source of truth: after a successful visit the page props carry
 * the new date, so nothing here keeps a draft of it. The course is chosen from a
 * server-backed catalogue search, and the same existence rule is revalidated on submit.
 */
export function EventEditor({ action, kinds, defaultDate, defaultTime, referenceHref, onRecorded }: EditorProps) {
    const fields: Field[] = [
        { ...field('title', 'Title'), maxLength: 191 },
        { ...field('date', 'Date'), type: 'date', initial: defaultDate },
        { ...field('time', 'Time (WAT, UTC+01:00)'), type: 'time', initial: defaultTime },
        {
            ...field('kind', 'Event type'),
            options: kinds.map(({ kind }) => ({ id: kind, name: kind })),
        },
        {
            ...field('reference', 'Course or unit'),
            optional: true,
            lookup: referenceHref,
            description: 'Leave empty for a date that applies to the whole institution.',
        },
    ];

    return (
        <RecordForm
            title="Save event"
            action={action}
            fields={fields}
            preserveScroll
            onSuccess={onRecorded}
        />
    );
}
