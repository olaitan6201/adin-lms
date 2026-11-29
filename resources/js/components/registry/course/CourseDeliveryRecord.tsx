import { Records, cap, status } from '@/components/registry/Records';
import { Note } from '@/components/ui/feedback/Note';
import type { CourseOffering } from '@/types/registry/course';

function team(offering: CourseOffering): string {
    return offering.lecturers.length === 0 ? 'No lecturer allocated' : offering.lecturers.join(', ');
}

export function CourseDeliveryRecord({ offerings }: { offerings: CourseOffering[] }) {
    if (offerings.length === 0) {
        return (
            <Note amber>
                This course is not attached to an offering, so there is no delivery record, lesson sequence or
                assessment plan to read. Offerings are created from the delivery desk.
            </Note>
        );
    }

    return (
        <Records
            title="Delivery record"
            subtitle="Every offering that teaches a listing of this course"
            actions={status(`${offerings.length} offering(s)`)}
            columns={['Offering', 'Period', 'Listing', 'Delivery mode', 'Learners', 'Teaching team', 'State']}
            rowKeys={offerings.map((offering) => offering.id)}
            rows={offerings.map((offering) => [
                <span key="offering" className="font-mono text-[12px] text-ink-700">
                    {offering.label}
                </span>,
                <span key="context" className="text-[12.5px] text-ink-600">
                    {offering.context ?? 'No semester recorded'}
                </span>,
                <span key="listing" className="text-[13px] text-ink-800">
                    {offering.listing ?? 'Listing without a title'}
                </span>,
                <span key="mode" className="text-[12.5px] text-ink-600">
                    {offering.mode === null ? '—' : cap(offering.mode.replaceAll('-', ' '))}
                </span>,
                <span key="learners" className="tnum text-[13px] text-ink-900">
                    {offering.learners}
                </span>,
                <span key="team" className="text-[12.5px] text-ink-600">
                    {team(offering)}
                </span>,
                status(offering.state ?? 'draft'),
            ])}
        />
    );
}
