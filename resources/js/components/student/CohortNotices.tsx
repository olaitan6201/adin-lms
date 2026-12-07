import { Section } from '@/components/overview/AdminOverviewSection';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentNoticeRow } from '@/types/student/overview';

/** Newest first is the server's ordering. Notices are read, not clicked: the row is not a link. */
function noticesBody(notices: readonly StudentNoticeRow[]) {
    if (notices.length === 0) {
        return (
            <EmptyState
                icon="megaphone"
                title="No notices for your courses"
                description="Announcements published to your cohort or your faculty appear here, newest first."
            />
        );
    }

    return (
        <ul className="divide-y divide-ink-100">
            {notices.map((notice) => (
                <li
                    key={notice.id}
                    className="py-3"
                >
                    <p className="text-[13px] font-medium text-ink-800">{notice.title}</p>
                    <p className="mt-0.5 text-xs text-ink-500">{notice.meta}</p>
                    <p className="mt-1 text-[11px] text-ink-500">{notice.time}</p>
                </li>
            ))}
        </ul>
    );
}

export function CohortNotices({ notices }: { notices: readonly StudentNoticeRow[] }) {
    return (
        <Section
            title="Notices for you"
            subtitle="Published to the whole cohort"
        >
            {noticesBody(notices)}
        </Section>
    );
}
