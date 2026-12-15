import { useEffect, useRef, useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Note } from '@/components/ui/feedback/Note';
import { toast } from '@/components/ui/feedback/Toaster';
import { Card } from '@/components/ui/layout/Card';
import { SebNotice } from './SebNotice';
import { formatCountdown, remainingSeconds, saveStamp } from './countdown';
import { PaperFacts } from './PaperFacts';
import type { IntegrityPolicy } from '@/types/student/exams';
import type { PaperAttempt } from './paperProps';
import type { SebHall } from '@/types/assessments/seb';

const WARNING_SECONDS = 300;
const WARNING_COPY = 'Five minutes remain in the examination window.';
const CLOSED_COPY = 'The hall has ended this attempt. Reload the paper to see its final status.';

type Props = {
    attempt: PaperAttempt;
    /** How many questions the paper this attempt was issued carries. */
    questionCount: number;
    integrity: IntegrityPolicy;
    active: boolean;
    /** Whether the hall told a signal of this page's that the attempt is closed. */
    hallEnded: boolean;
    /** Whether an answer on this paper is still waiting for the server. */
    saving: boolean;
    /** When the page last saw a save acknowledged, or null when none has been this visit. */
    acknowledgedAt: number | null;
    /** The sitting's Safe Exam Browser condition, absent while the paper asks for no particular client. */
    seb?: SebHall;
};

/**
 * The window this sitting is open in: the countdown the server set, the state of the answers on the
 * page and the facts the attempt carries. Nothing here decides anything about the attempt — it reads
 * `expires_at` and reports it, and says to reload when the window has run out or the hall has closed the
 * sitting early.
 *
 * The SEB block travels with the window rather than the questions, because it is about how the paper gets
 * opened at all. It states the sitting's ask and hands over the launch link, the configuration file and the
 * client's download page; it never says whether this page is running inside SEB, because it cannot. It is read
 * while the attempt is open — once the paper is finished, the way out of SEB is printed beside its status.
 */
export function PaperAccessCard({
    attempt,
    questionCount,
    integrity,
    active,
    hallEnded,
    saving,
    acknowledgedAt,
    seb,
}: Props) {
    const now = useSeconds(active || acknowledgedAt !== null);
    const seconds = remainingSeconds(attempt.expires_at, now);
    const closed = seconds <= 0 || hallEnded;
    const stamp = saveStamp(acknowledgedAt, now);
    useWarning(active, seconds);

    return (
        <Card title="Access window">
            <div className="space-y-4">
                {active && (
                    <div className="rounded-xl bg-ink-900 p-4 text-white">
                        <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-400">
                            Time remaining
                        </p>
                        <p
                            role="timer"
                            className={`tnum mt-1 font-mono text-3xl font-medium tracking-tight ${
                                !closed && seconds <= WARNING_SECONDS ? 'text-amber-400' : ''
                            }`}
                        >
                            {formatCountdown(seconds)}
                        </p>
                        {!closed && (
                            <p className="mt-2 text-[11.5px] text-ink-400">Auto-submits at 00:00</p>
                        )}
                    </div>
                )}
                {active && closed && (
                    <Note tone="rose">{CLOSED_COPY}</Note>
                )}
                <div className="flex items-center justify-between gap-3 rounded-xl border border-ink-100 p-3">
                    <span className="flex items-center gap-2 text-[12.5px] text-ink-600">
                        <Icon
                            name="save"
                            className="h-4 w-4 shrink-0 text-brand-700"
                        />
                        {saving ? 'Saving…' : 'All responses saved'}
                    </span>
                    {stamp !== '' && (
                        <span className="text-[11px] text-ink-500">{stamp}</span>
                    )}
                </div>
                <PaperFacts
                    attempt={attempt}
                    questionCount={questionCount}
                    integrity={integrity}
                />
                {active && seb?.required === true && (
                    <SebNotice seb={seb} />
                )}
            </div>
        </Card>
    );
}

/** The wall clock the card reads, refreshed every second while there is something to refresh. */
function useSeconds(live: boolean): number {
    const [now, setNow] = useState(() => Date.now());

    useEffect(() => {
        if (!live) {
            return;
        }

        const read = () => setNow(Date.now());
        const timer = window.setInterval(read, 1000);
        document.addEventListener('visibilitychange', read);

        return () => {
            window.clearInterval(timer);
            document.removeEventListener('visibilitychange', read);
        };
    }, [live]);

    return now;
}

/**
 * The five-minute notice, once per visit.
 *
 * The condition is `<= 300` rather than `=== 300` because a background tab throttles its timers and
 * can step clean over the exact boundary. The client never submits: the window closing is the
 * server's doing, and the page says so at zero instead of claiming a submission it did not see.
 */
function useWarning(active: boolean, seconds: number): void {
    const raised = useRef(false);

    useEffect(() => {
        if (raised.current || !active || seconds <= 0 || seconds > WARNING_SECONDS) {
            return;
        }

        raised.current = true;
        toast(WARNING_COPY, 'amber');
    }, [active, seconds]);
}
