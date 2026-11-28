import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import {
    registerStatuses,
    type RegisterMark,
    type RegisterStatus,
    type RosterLearner,
    type Session,
} from '@/types/assessments/attendance';
import { Drawer } from '../Drawer';
import { SessionVerification } from './SessionVerification';
import { needsReason, type Marks, type Reasons } from './registerMarks';

const selectedTone: Record<RegisterStatus, string> = {
    present: 'bg-brand-600 text-white',
    absent: 'bg-rose-600 text-white',
    excused: 'bg-ink-700 text-white',
};

function LearnerRow({
    learner,
    value,
    correction,
    reason,
    error,
    change,
    explain,
}: {
    learner: RosterLearner;
    value: RegisterMark;
    correction: boolean;
    reason: string;
    error?: string;
    change: (learner: string, status: RegisterStatus) => void;
    explain: (learner: string, reason: string) => void;
}) {
    return (
        <div className="py-2">
            <div
                role="radiogroup"
                aria-label={learner.name}
                className="flex items-center gap-3"
            >
                <span className="min-w-0 flex-1">
                    <span className="block truncate text-[13px] text-ink-700">{learner.name}</span>
                    <span className="block truncate text-[11px] text-ink-500">{learner.matric}</span>
                </span>
                <div className="flex items-center gap-1">
                    {registerStatuses.map((status) => {
                        const checked = value === status;
                        const tone = checked
                            ? selectedTone[status]
                            : 'bg-white text-ink-500 hover:bg-ink-50';

                        return (
                            <label
                                key={status}
                                className={`cursor-pointer rounded-md px-2 py-1 text-[11px] font-semibold capitalize transition-colors focus-within:ring-2 focus-within:ring-brand-500 ${tone}`}
                            >
                                <input
                                    type="radio"
                                    className="sr-only"
                                    name={learner.value}
                                    checked={checked}
                                    onChange={() => change(learner.value, status)}
                                />
                                {status}
                            </label>
                        );
                    })}
                </div>
            </div>
            {correction && (
                <label className="mt-2 block">
                    <span className="text-[11px] font-semibold text-amber-800">
                        Reason for correcting {learner.name.split(' ')[0]}'s mark
                    </span>
                    <input
                        className="mt-1 w-full rounded-lg border border-amber-300 bg-amber-50/60 px-2.5 py-1.5 text-[13px]"
                        aria-label={`Reason for correcting ${learner.name}`}
                        value={reason}
                        onChange={(event) => explain(learner.value, event.target.value)}
                    />
                </label>
            )}
            {error && <p className="mt-1 text-[12px] text-rose-700">{error}</p>}
        </div>
    );
}

interface RegisterProps {
    session: Session;
    roster: RosterLearner[];
    codeSuffix?: string;
    initial: Marks;
    persisted?: boolean;
    busy?: boolean;
    errors?: Record<string, string>;
    rotateCode?: () => void;
    close: () => void;
    save: (marks: Marks, reasons: Reasons) => void;
}

export function RegisterEditor({
    session,
    roster,
    codeSuffix,
    initial,
    persisted = false,
    busy = false,
    errors = {},
    rotateCode,
    close,
    save,
}: RegisterProps) {
    const [marks, setMarks] = useState(initial);
    const [reasons, setReasons] = useState<Reasons>({});

    function markAllPresent() {
        setMarks((previous) =>
            Object.fromEntries(Object.keys(previous).map((learner) => [learner, 'present'])),
        );
    }

    function saveRegister() {
        save(marks, reasons);
    }

    function changeMark(learner: string, status: RegisterStatus) {
        setMarks((previous) => ({ ...previous, [learner]: status }));
    }

    function explainMark(learner: string, reason: string) {
        setReasons((previous) => ({ ...previous, [learner]: reason }));
    }

    return (
        <Drawer
            title={session.title}
            subtitle={`${session.course} · ${session.date}, ${session.time}`}
            close={close}
        >
            <Card
                title="Register"
                subtitle={`${roster.length} editable learners`}
                actions={
                    <>
                        <Action size="sm" variant="ghost" onClick={markAllPresent}>
                            All present
                        </Action>
                        <Action
                            size="sm"
                            variant="primary"
                            disabled={busy}
                            onClick={saveRegister}
                        >
                            Save register
                        </Action>
                    </>
                }
            >
                <div className="divide-y divide-ink-100">
                    {roster.map((learner) => (
                        <LearnerRow
                            key={learner.value}
                            learner={learner}
                            value={marks[learner.value]}
                            correction={needsReason(initial, marks, learner.value)}
                            reason={reasons[learner.value] ?? ''}
                            error={errors[`marks.${learner.value}.reason`]}
                            change={changeMark}
                            explain={explainMark}
                        />
                    ))}
                </div>
            </Card>
            {(!persisted || session.code) && (
                <SessionVerification
                    course={session.course}
                    code={persisted ? (session.code ?? '') : `${session.course}-${codeSuffix ?? ''}`}
                    persisted={persisted}
                    rotate={rotateCode}
                    busy={busy}
                />
            )}
            {persisted ? (
                <Note tone="sky">
                    Saving records each change against this class with your name and the time, and correcting a
                    marked learner requires a reason.
                </Note>
            ) : (
                <Note tone="sky">
                    A student marked excused keeps the session in their history but it does not count against
                    their percentage.
                </Note>
            )}
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                <Action variant="primary" disabled={busy} onClick={saveRegister}>
                    {busy ? 'Saving…' : 'Save register'}
                </Action>
            </div>
        </Drawer>
    );
}
