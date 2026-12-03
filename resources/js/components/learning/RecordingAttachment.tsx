import { useRef, useState, type FormEvent } from 'react';
import type { Recording } from '@/types/learning/study';
import { ClassroomSaveError, postClassroom } from './classroomRequests';

export function RecordingAttachment({ recording, saved, cancel }: {
    recording: Recording;
    saved: () => void;
    cancel: () => void;
}) {
    const [busy, setBusy] = useState(false);
    const [errors, setErrors] = useState<Record<string, string>>({});
    const saving = useRef(false);

    async function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        if (saving.current || !recording.attachmentUrl) {
            return;
        }

        const values = new FormData(event.currentTarget);
        const moduleId = String(values.get('moduleId') ?? '');
        const name = String(values.get('name') ?? '').trim();
        saving.current = true;
        setBusy(true);
        setErrors({});
        try {
            await postClassroom(recording.attachmentUrl, { moduleId, name });
            saved();
        } catch (failure) {
            setErrors(failure instanceof ClassroomSaveError
                ? failure.fields
                : { form: failure instanceof Error ? failure.message : 'Unable to attach. Please retry.' });
        } finally {
            saving.current = false;
            setBusy(false);
        }
    }

    return (
        <form className="space-y-4" onSubmit={submit} aria-busy={busy}>
            {Object.keys(errors).length > 0 && (
                <p role="alert" className="text-sm text-rose-700">
                    {errors.form ?? 'Check the highlighted fields. The resource has not been changed.'}
                </p>
            )}
            <label className="block">
                <span className="label">Module in {recording.course}</span>
                <select
                    className="select"
                    name="moduleId"
                    defaultValue={recording.moduleId ?? ''}
                    required
                    disabled={busy}
                    aria-invalid={Boolean(errors.moduleId)}
                    aria-describedby={errors.moduleId ? 'attachment-module-error' : undefined}
                >
                    <option value="">Choose a module</option>
                    {recording.modules.map((module) => (
                        <option key={module.id} value={module.id}>{module.title}</option>
                    ))}
                </select>
                {errors.moduleId && <span id="attachment-module-error" className="text-sm text-rose-700">{errors.moduleId}</span>}
            </label>
            <label className="block">
                <span className="label">Resource name</span>
                <input
                    className="input"
                    name="name"
                    defaultValue={recording.title}
                    maxLength={120}
                    required
                    disabled={busy}
                    aria-invalid={Boolean(errors.name)}
                    aria-describedby={errors.name ? 'attachment-name-error' : undefined}
                />
                {errors.name && <span id="attachment-name-error" className="text-sm text-rose-700">{errors.name}</span>}
            </label>
            <p className="text-sm text-ink-500">
                This moves the existing resource to the selected module in this offering and updates its name.
                It does not upload a new recording or change publication status.
            </p>
            <div className="flex flex-wrap gap-2">
                <button
                    type="button"
                    className="btn btn-outline"
                    onClick={cancel}
                    disabled={busy}
                >
                    Cancel
                </button>
                <button type="submit" className="btn btn-primary" disabled={busy || !recording.attachmentUrl}>
                    {busy ? 'Attaching…' : 'Attach'}
                </button>
            </div>
        </form>
    );
}
