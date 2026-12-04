import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import {
    initialMarks,
    markChanges,
    type Marks,
    type Reasons,
} from '@/components/assessments/attendance/registerMarks';
import { loadRegister, markPayload } from '@/components/learning/classroomRegisterRequest';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { Register, RegisterStatus } from '@/types/assessments/attendance';
import type { AttendanceRegisterRow } from '@/types/lecturer/attendance';

/**
 * Reads, edits, saves and re-reads one class register, leaving the desk in place so a lecturer
 * never loses the screen they were taking attendance from.
 */
export function useAttendanceRegister(row: AttendanceRegisterRow) {
    const { notify } = useWorkspaceOverlays();
    const [data, setData] = useState<Register | null>(null);
    const [initial, setInitial] = useState<Marks>({});
    const [marks, setMarks] = useState<Marks>({});
    const [reasons, setReasons] = useState<Reasons>({});
    const [errors, setErrors] = useState<Record<string, string>>({});
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const [busy, setBusy] = useState(false);

    useEffect(() => {
        const controller = new AbortController();
        loadRegister(row.registerUrl, controller.signal)
            .then((next) => {
                const start = initialMarks(next.session, next.participants);
                setData(next);
                setInitial(start);
                setMarks(start);
            })
            .catch((error: unknown) => {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [row.registerUrl, attempt]);

    function refresh() {
        setData(null);
        setFailed(false);
        setErrors({});
        setAttempt((current) => current + 1);
    }

    function markAllPresent() {
        setMarks((previous) => Object.fromEntries(Object.keys(previous).map((learner) => [learner, 'present'])));
    }

    function changeMark(learner: string, status: RegisterStatus) {
        setMarks((previous) => ({ ...previous, [learner]: status }));
    }

    function explainMark(learner: string, reason: string) {
        setReasons((previous) => ({ ...previous, [learner]: reason }));
    }

    function save() {
        if (!data || busy) {
            return;
        }

        const changes = markChanges(initial, marks, reasons);
        if (changes.length === 0) {
            notify('No attendance changes to save.');
            return;
        }

        router.post(
            data.store,
            { marks: markPayload(changes) },
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => {
                    setBusy(true);
                    setErrors({});
                },
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    notify('Register saved and attendance updated.');
                    refresh();
                    router.reload({ only: ['desk'] });
                },
                onError: (failures) => {
                    setErrors(failures);
                    notify('Add a reason for every corrected mark.');
                },
            },
        );
    }

    function rotateCode() {
        if (!data || busy) {
            return;
        }

        const message = data.session.code === null ? 'Session code issued.' : 'Session code refreshed.';
        router.post(
            data.code,
            {},
            {
                preserveScroll: true,
                preserveState: true,
                onStart: () => setBusy(true),
                onFinish: () => setBusy(false),
                onSuccess: () => {
                    notify(message);
                    refresh();
                },
            },
        );
    }

    return {
        data,
        initial,
        marks,
        reasons,
        errors,
        failed,
        busy,
        refresh,
        markAllPresent,
        changeMark,
        explainMark,
        save,
        rotateCode,
    };
}
