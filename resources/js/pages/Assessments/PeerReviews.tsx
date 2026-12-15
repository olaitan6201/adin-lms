import { Head } from '@inertiajs/react';
import { AssessmentWorkspace } from '@/components/assessments/AssessmentWorkspace';
import { PeerReviewPlanForm } from '@/components/assessments/assignments/PeerReviewPlanForm';
import { PeerReviewRows } from '@/components/assessments/assignments/PeerReviewRows';
import { Post } from '@/components/assessments/Post';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import type { PeerReviewPlan, PeerReviewProps } from '@/types/assessments/peerReviews';

/** Whether a reviewer may act at all, said in the two flags the desk is given. */
function planState(plan: PeerReviewPlan): { label: string; tone: string } {
    if (!plan.enabled) {
        return { label: 'Peer review is off', tone: 'slate' };
    }

    if (plan.closed) {
        return { label: 'Review window closed', tone: 'amber' };
    }

    if (plan.open) {
        return { label: 'Reviewers may act', tone: 'emerald' };
    }

    return { label: 'Review window not open', tone: 'sky' };
}

export default function PeerReviews({ assignment, desk, flash: notice }: PeerReviewProps) {
    const state = planState(desk.peer);

    return (
        <AssessmentWorkspace>
            <Head title={`Peer review · ${assignment.title}`} />
            <header className="space-y-3">
                <p className="text-sm font-medium text-muted-foreground">
                    Peer review · {assignment.course}
                </p>
                <h1 className="text-3xl font-semibold tracking-tight">{assignment.title}</h1>
                <p>
                    {`${assignment.groupWork ? 'Group assignment' : 'Individual assignment'} · due `}
                    <time dateTime={assignment.dueAt}>{new Date(assignment.dueAt).toLocaleString()}</time>
                    {' · closes '}
                    <time dateTime={assignment.closesAt}>
                        {new Date(assignment.closesAt).toLocaleString()}
                    </time>
                </p>
                <p>
                    A peer score is advisory. The mark a learner reads is still the one recorded on this
                    assignment, and a reviewer stays pseudonymous wherever the plan is blind.
                </p>
            </header>
            <div aria-live="polite" className="empty:hidden" role="status">
                {notice && <Note tone="emerald">{notice}</Note>}
            </div>
            <div className="assessment-split">
                <div className="assessment-panel space-y-4">
                    <h2 className="text-xl font-semibold tracking-tight">Review plan</h2>
                    <p className="flex flex-wrap items-center gap-2">
                        <Badge tone={state.tone}>{state.label}</Badge>
                        {desk.peer.enabled && <span>{desk.peer.influenceLabel}</span>}
                    </p>
                    <PeerReviewPlanForm action={assignment.settings} plan={desk.peer} />
                    <h3 className="font-semibold">Pairing</h3>
                    <Post button="Pair now" url={`${assignment.settings}/assign`}>
                        <p>
                            Books reviewers onto the scripts that have none. Running it again fills the gaps and
                            never disturbs a review already written.
                        </p>
                    </Post>
                </div>
                <div className="assessment-panel">
                    <PeerReviewRows
                        counts={desk.counts}
                        influence={desk.peer.influenceLabel}
                        rows={desk.rows}
                        url={`/assignments/${assignment.id}`}
                    />
                </div>
            </div>
        </AssessmentWorkspace>
    );
}
