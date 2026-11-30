import { router } from '@inertiajs/react';
import { useState } from 'react';
import AttendanceDesk from '@/components/assessments/AttendanceDesk';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { MarkChange } from '@/components/assessments/attendance/registerMarks';
import type { AttendanceBand, Learner, Register, Session } from '@/types/assessments/attendance';

type MarkPayload = Record<string, { status: string; reason: string | null }>;

export default function AdminAttendance({
    attendanceSessions,
    learners,
    bands,
    sessionCount,
    base,
    register,
}: {
    attendanceSessions: Session[];
    learners: Learner[];
    bands: AttendanceBand[];
    sessionCount: number;
    base: string;
    register: Register | null;
}) {
    const { notify } = useWorkspaceOverlays();
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    function open(session: Session) {
        router.visit(`${base}/${session.id}/register`, { preserveScroll: true });
    }

    function close() {
        setErrors({});
        router.visit(base, { preserveScroll: true });
    }

    function persist(changes: MarkChange[]) {
        if (!register) {
            return;
        }

        router.post(
            register.store,
            { marks: payload(changes) },
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => notify('Attendance saved.'),
                onError: (failures) => {
                    setErrors(failures);
                    notify('Add a reason for every corrected mark.');
                },
            },
        );
    }

    function rotateCode() {
        if (!register) {
            return;
        }

        const message = register.session.code === null ? 'Session code issued.' : 'Session code refreshed.';

        router.post(
            register.code,
            {},
            {
                preserveScroll: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => notify(message),
            },
        );
    }

    return (
        <AttendanceDesk
            attendanceSessions={attendanceSessions}
            learners={learners}
            bands={bands}
            sessionCount={sessionCount}
            register={register}
            busy={busy}
            errors={errors}
            openRegister={open}
            closeRegister={close}
            rotateCode={rotateCode}
            submit={persist}
        />
    );
}

function payload(changes: MarkChange[]): MarkPayload {
    return Object.fromEntries(
        changes.map(({ user_id: learner, ...mark }) => [learner, mark]),
    );
}
