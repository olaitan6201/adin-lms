import { Link } from '@inertiajs/react';
import { CommunityPage } from '../../components/community/Elements';
import { RecordPanel } from '@/components/shared/records/WorkspaceRecord';

type Props = {
    email: string;
    profileUrl: string;
    deskUrl: string | null;
    sessionsUrl: string | null;
};

const categories = [
    ['Courses and materials', 'Course publication and newly released learning materials.'],
    ['Assignments and submissions', 'New assignments, upcoming deadlines and submissions ready for staff review.'],
    ['Examinations and results', 'Scheduled examinations and results released to the individual student.'],
    ['Announcements', 'Institutional announcements and notices for your courses.'],
];

export default function NotificationSettings({ email, profileUrl, deskUrl, sessionsUrl }: Props) {
    return (
        <CommunityPage
            title="Notification settings"
            description="See which academic notices reach you and where to find them."
        >
            <RecordPanel
                title="What you are notified about"
                description="Your courses and role determine which notices appear in your inbox."
            >
                <dl className="divide-y divide-ink-100">
                    {categories.map(([name, description]) => (
                        <div key={name} className="grid gap-1 py-3 first:pt-0 last:pb-0 sm:grid-cols-[12rem_1fr]">
                            <dt className="font-medium text-ink-900">{name}</dt>
                            <dd className="text-ink-600">{description}</dd>
                        </div>
                    ))}
                </dl>
            </RecordPanel>
            <div className="grid gap-5 xl:grid-cols-2">
                <RecordPanel title="Delivery channels" description="Academic notices reach your inbox, and your mailbox when the email channel is on.">
                    <div>
                        <h3 className="font-medium">Email</h3>
                        <p className="text-ink-600">
                            An email alert is queued for {email}. Sign in to read the full notice.
                        </p>
                    </div>
                    <div>
                        <h3 className="font-medium">Push notification and SMS</h3>
                        <p className="text-ink-600">
                            These are saved per category with your preferences. Academic notices leave the portal by
                            email.
                        </p>
                    </div>
                    <div className="flex flex-wrap gap-2">
                        {deskUrl && (
                            <Link className="btn btn-primary btn-sm" href={deskUrl}>
                                Choose what reaches you
                            </Link>
                        )}
                        <Link className="btn btn-outline btn-sm" href={profileUrl}>
                            View my profile
                        </Link>
                    </div>
                </RecordPanel>
                <RecordPanel title="Timing and devices" description="Delivery follows the schedule saved on your account.">
                    <div>
                        <h3 className="font-medium">Quiet hours, digests and escalation</h3>
                        <p className="text-ink-600">
                            A notice set to a daily or weekly digest is held to the digest window and delivered after
                            it, never dropped. Nothing is escalated to another officer automatically.
                        </p>
                    </div>
                    <div>
                        <h3 className="font-medium">Signed-in devices</h3>
                        <p className="text-ink-600">
                            The sessions signed in on your account are listed with the notification settings desk.
                        </p>
                    </div>
                    {sessionsUrl && (
                        <Link className="btn btn-outline btn-sm justify-self-start" href={sessionsUrl}>
                            View institutional sessions
                        </Link>
                    )}
                </RecordPanel>
            </div>
        </CommunityPage>
    );
}
