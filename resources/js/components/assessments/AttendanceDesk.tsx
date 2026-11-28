import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type {
    AttendanceBand,
    Learner,
    Register,
    RosterLearner,
    Session,
} from '@/types/assessments/attendance';
import { Sections } from './Sections';
import { AttendanceDistribution } from './attendance/AttendanceDistribution';
import { AttendanceHistory } from './attendance/AttendanceHistory';
import { AttendanceReport } from './attendance/AttendanceReport';
import { ClassRegisters } from './attendance/ClassRegisters';
import { RegisterEditor } from './attendance/RegisterEditor';
import {
    applyMarks,
    initialMarks,
    markChanges,
    type MarkChange,
    type Marks,
    type Reasons,
} from './attendance/registerMarks';

interface AttendanceDeskProps {
    lecturer?: boolean;
    attendanceSessions: Session[];
    learners: Learner[];
    bands: readonly AttendanceBand[];
    sessionCount: number;
    roster?: RosterLearner[];
    codeSuffix?: string;
    register?: Register | null;
    busy?: boolean;
    errors?: Record<string, string>;
    openRegister?: (session: Session) => void;
    closeRegister?: () => void;
    rotateCode?: () => void;
    submit?: (changes: MarkChange[]) => void;
}

export default function AttendanceDesk({
    lecturer = false,
    attendanceSessions,
    learners,
    bands,
    sessionCount,
    roster = [],
    codeSuffix,
    register = null,
    busy = false,
    errors = {},
    openRegister,
    closeRegister,
    rotateCode,
    submit,
}: AttendanceDeskProps) {
    const [tab, setTab] = useState(0);
    const [sessions, setSessions] = useState(attendanceSessions);
    const [draft, selectSession] = useState<Session>();
    const [registers, setRegisters] = useState<Record<string, Marks>>({});
    const description = lecturer
        ? 'Take a register for your classes and keep an eye on students whose attendance is slipping.'
        : 'Institution-wide attendance monitoring with per-student history and threshold alerts.';
    const open = register?.session ?? draft;
    const rows = register ? register.participants : roster;
    const current = open ? registers[open.id] ?? initialMarks(open, rows) : {};

    function close() {
        if (register && closeRegister) {
            closeRegister();

            return;
        }

        selectSession(undefined);
    }

    function save(selected: Marks, reasons: Reasons) {
        if (!open) {
            return;
        }

        if (register && submit) {
            submit(markChanges(initialMarks(open, rows), selected, reasons));

            return;
        }

        const original = registers[open.id] ?? initialMarks(open, roster);
        const updated = applyMarks(open, original, selected);
        setRegisters((previous) => ({ ...previous, [open.id]: selected }));
        setSessions((previous) => previous.map((row) => (row.id === open.id ? updated : row)));
        selectSession(undefined);
    }

    function show(session: Session) {
        if (register && openRegister) {
            openRegister(session);

            return;
        }

        selectSession(session);
    }

    return (
        <div className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Attendance"
                title="Attendance"
                description={description}
                actions={
                    <>
                        <AttendanceReport sessions={sessions} />
                        <Action
                            variant="primary"
                            icon="calendarCheck"
                            disabled={!sessions.length}
                            onClick={() => sessions[0] && show(sessions[0])}
                        >
                            Open register
                        </Action>
                    </>
                }
            />
            <Sections
                counts={[sessions.length]}
                labels={['Class registers', 'Per-student history']}
                active={tab}
                change={setTab}
            />
            {tab === 0 ? (
                <>
                    <ClassRegisters sessions={sessions} open={show} />
                    <AttendanceDistribution bands={bands} />
                </>
            ) : (
                <AttendanceHistory learners={learners} sessionCount={sessionCount} />
            )}
            {open && (
                <RegisterEditor
                    key={open.id}
                    session={open}
                    roster={rows}
                    codeSuffix={codeSuffix}
                    initial={current}
                    persisted={register !== null}
                    busy={busy}
                    errors={errors}
                    rotateCode={rotateCode}
                    close={close}
                    save={save}
                />
            )}
        </div>
    );
}
