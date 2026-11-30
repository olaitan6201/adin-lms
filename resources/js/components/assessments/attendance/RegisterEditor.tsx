import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import type { RegisterStatus, RosterLearner, Session } from '@/types/assessments/attendance';
import { Drawer } from '../Drawer';
import { RegisterRoster } from './RegisterRoster';
import { SessionVerification } from './SessionVerification';
import type { Marks, Reasons } from './registerMarks';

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
                <RegisterRoster
                    roster={roster}
                    initial={initial}
                    marks={marks}
                    reasons={reasons}
                    errors={errors}
                    change={changeMark}
                    explain={explainMark}
                />
            </Card>
            {!(persisted && session.state === 'cancelled') && (
                <SessionVerification
                    course={session.course}
                    code={persisted ? (session.code ?? null) : `${session.course}-${codeSuffix ?? ''}`}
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
