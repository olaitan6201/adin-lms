import type { ReactNode } from 'react';
import { LearnerTime } from '@/components/calendar/LearnerTime';
import type { IntegrityPolicy } from '@/types/student/exams';
import type { PaperAttempt } from './paperProps';

/**
 * The facts about this sitting the server actually holds.
 *
 * A row is left out when there is nothing true to print in it, which is why an exam with no integrity
 * policy carries no invigilation line at all. Window times are said on the reader's own clock.
 */
export function PaperFacts({
    attempt,
    questionCount,
    integrity,
}: {
    attempt: PaperAttempt;
    questionCount: number;
    integrity: IntegrityPolicy;
}) {
    const invigilation = monitoringClaims(integrity);

    return (
        <dl className="divide-y divide-ink-100 text-[13px]">
            <Fact label="Questions on your paper">{questionCount}</Fact>
            <Fact label="Opens">
                <LearnerTime instant={attempt.opens_at} />
            </Fact>
            <Fact label="Closes">
                <LearnerTime instant={attempt.closes_at} />
            </Fact>
            <Fact label="This attempt ends">
                <LearnerTime instant={attempt.expires_at} />
            </Fact>
            <Fact label="Attempts allowed">
                {`${attempt.ordinal} of ${attempt.max_attempts}`}
            </Fact>
            <Fact label="Total marks">{attempt.total_marks}</Fact>
            {invigilation !== '' && (
                <Fact label="Invigilation">{invigilation}</Fact>
            )}
        </dl>
    );
}

function Fact({ label, children }: { label: string; children: ReactNode }) {
    return (
        <div className="flex justify-between gap-3 py-2.5">
            <dt className="text-ink-500">{label}</dt>
            <dd className="tnum font-medium text-ink-800">{children}</dd>
        </div>
    );
}

/** Only what this deployment records, joined for one row; empty means nothing is monitored. */
function monitoringClaims(policy: IntegrityPolicy): string {
    const claims: string[] = [];

    if (policy.observe_visibility) {
        claims.push('Page-visibility recording');
    }

    if (policy.prevent_copy) {
        claims.push('Copying restricted');
    }

    return claims.join(' · ');
}
