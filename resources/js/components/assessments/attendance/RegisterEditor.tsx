import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import {
    registerStatuses,
    type Learner,
    type RegisterMark,
    type RegisterStatus,
    type Session,
} from '@/types/assessments/attendance';
import { Drawer } from '../Drawer';
import { SessionVerification } from './SessionVerification';
import type { Marks } from './registerMarks';

const selectedTone: Record<RegisterStatus, string> = {
    present: 'bg-brand-600 text-white',
    late: 'bg-amber-500 text-white',
    absent: 'bg-rose-600 text-white',
    excused: 'bg-ink-700 text-white',
};

function LearnerRow({
    learner,
    value,
    change,
}: {
    learner: Learner;
    value: RegisterMark;
    change: (matric: string, status: RegisterStatus) => void;
}) {
    return (
        <div
            role="radiogroup"
            aria-label={learner.name}
            className="flex items-center gap-3 py-2"
        >
            <span
                aria-hidden="true"
                className="min-w-0 flex-1 truncate text-[13px] text-ink-700"
            >
                {learner.name}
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
                                name={learner.matric}
                                checked={checked}
                                onChange={() => change(learner.matric, status)}
                            />
                            {status}
                        </label>
                    );
                })}
            </div>
        </div>
    );
}

interface RegisterProps {
    session: Session;
    roster: Learner[];
    codeSuffix: string;
    initial: Marks;
    close: () => void;
    save: (marks: Marks) => void;
}

export function RegisterEditor({ session, roster, codeSuffix, initial, close, save }: RegisterProps) {
    const [marks, setMarks] = useState(initial);

    function markAllPresent() {
        setMarks((previous) =>
            Object.fromEntries(Object.keys(previous).map((matric) => [matric, 'present'])),
        );
    }

    function saveRegister() {
        save(marks);
    }

    function changeMark(matric: string, status: RegisterStatus) {
        setMarks((previous) => ({ ...previous, [matric]: status }));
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
                        <Action size="sm" variant="primary" onClick={saveRegister}>
                            Save register
                        </Action>
                    </>
                }
            >
                <div className="divide-y divide-ink-100">
                    {roster.map((learner) => (
                        <LearnerRow
                            key={learner.matric}
                            learner={learner}
                            value={marks[learner.matric]}
                            change={changeMark}
                        />
                    ))}
                </div>
            </Card>
            <SessionVerification course={session.course} codeSuffix={codeSuffix} />
            <Note tone="sky">
                A student marked excused keeps the session in their history but it does not count against their percentage.
            </Note>
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                <Action variant="primary" onClick={saveRegister}>
                    Save register
                </Action>
            </div>
        </Drawer>
    );
}
