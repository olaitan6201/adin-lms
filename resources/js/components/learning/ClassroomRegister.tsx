import { router } from '@inertiajs/react';
import { useEffect, useState } from 'react';
import { Drawer } from '@/components/assessments/Drawer';
import { RegisterEditor } from '@/components/assessments/attendance/RegisterEditor';
import {
    initialMarks,
    markChanges,
    type Marks,
    type Reasons,
} from '@/components/assessments/attendance/registerMarks';
import { useWorkspaceOverlays } from '@/layouts/workspace/WorkspaceOverlays';
import type { Register } from '@/types/assessments/attendance';
import type { ClassSession } from '@/types/learning/study';
import { loadRegister, markPayload } from './classroomRegisterRequest';

/**
 * The classroom's in-place register: the page fetches the same payload the register URL serves and
 * saves through it, so the drawer never navigates away from a live session.
 */
export function ClassroomRegister({ session, close }: { session: ClassSession; close: () => void }) {
    const url = session.attendanceDataUrl;
    const { notify } = useWorkspaceOverlays();
    const [data, setData] = useState<Register | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});

    useEffect(() => {
        if (!url) {
            return;
        }

        const controller = new AbortController();
        loadRegister(url, controller.signal)
            .then((next) => setData(next))
            .catch((error: unknown) => {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    setFailed(true);
                }
            });

        return () => controller.abort();
    }, [url, attempt]);

    function refresh() {
        setData(null);
        setFailed(false);
        setAttempt((current) => current + 1);
    }

    function save(marks: Marks, reasons: Reasons) {
        if (!data || busy) {
            return;
        }

        const changes = markChanges(initialMarks(data.session, data.participants), marks, reasons);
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
                    notify('Attendance saved.');
                    refresh();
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

    if (!url) {
        return null;
    }

    if (!data) {
        return (
            <Drawer title={session.title} subtitle={`${session.course} · ${session.starts}`} close={close}>
                {failed ? (
                    <div className="space-y-3" role="alert">
                        <p>The attendance register could not be loaded.</p>
                        <button type="button" className="btn btn-outline btn-sm" onClick={refresh}>
                            Retry
                        </button>
                    </div>
                ) : (
                    <p role="status">Loading register…</p>
                )}
            </Drawer>
        );
    }

    return (
        <RegisterEditor
            key={`${data.session.id}-${attempt}`}
            session={data.session}
            roster={data.participants}
            initial={initialMarks(data.session, data.participants)}
            persisted
            busy={busy}
            errors={errors}
            rotateCode={rotateCode}
            close={close}
            save={save}
        />
    );
}
