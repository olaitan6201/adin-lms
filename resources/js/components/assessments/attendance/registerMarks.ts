import type {
    Register,
    RegisterMark,
    RegisterStatus,
    RosterLearner,
    Session,
} from '@/types/assessments/attendance';

export type Marks = Record<string, RegisterMark>;
export type Reasons = Record<string, string>;

/** Everyone the register can hold a mark for: the cohort, then the lecturers allocated to teach it. */
export function registerRoster(register: Register): RosterLearner[] {
    return [...register.participants, ...register.staff];
}

/** 'All present' is a cohort action: it must not write presence for staff who never recorded it. */
export function presentLearners(marks: Marks, learnerKeys: string[]): Marks {
    return Object.fromEntries(
        Object.entries(marks).map(([key, status]) => [
            key,
            learnerKeys.includes(key) ? 'present' : status,
        ]),
    );
}

export function initialMarks(session: Session, roster: RosterLearner[]): Marks {
    return Object.fromEntries(
        roster.map((learner) => [learner.value, session.state === 'scheduled' ? '' : learner.mark]),
    );
}

export function applyMarks(session: Session, original: Marks, updated: Marks): Session {
    function adjustedTotal(status: RegisterStatus) {
        const before = counted(original, status);
        const after = counted(updated, status);

        return Math.max(0, session[status] + after - before);
    }

    return {
        ...session,
        present: adjustedTotal('present'),
        absent: adjustedTotal('absent'),
        excused: adjustedTotal('excused'),
        state: session.state === 'scheduled' ? 'open' : session.state,
    };
}

function counted(marks: Marks, status: RegisterStatus): number {
    return Object.values(marks).filter((mark) => mark === status).length;
}

export function needsReason(original: Marks, updated: Marks, learner: string): boolean {
    const before = original[learner] ?? '';

    return before !== '' && before !== (updated[learner] ?? '');
}

export type MarkChange = { user_id: string; status: RegisterStatus; reason: string | null };

export function markChanges(
    original: Marks,
    updated: Marks,
    reasons: Reasons,
): MarkChange[] {
    return Object.entries(updated)
        .filter(([learner, status]) => status !== '' && (original[learner] ?? '') !== status)
        .map(([learner, status]) => ({
            user_id: learner,
            status: status as RegisterStatus,
            reason: needsReason(original, updated, learner) ? reasons[learner]?.trim() || null : null,
        }));
}
