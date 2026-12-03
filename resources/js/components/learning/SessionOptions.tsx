import type { ClassStatus } from '@/types/learning/classroom';
import type { SessionFieldsProps } from './SessionBasics';

export function SessionOptions({ session, draft, update, errors }: SessionFieldsProps) {
    return (
        <>
            <label className="block">
                <span className="label">Meeting link</span>
                <input
                    className="input"
                    type="url"
                    placeholder="https://"
                    value={draft.meetingLink}
                    disabled={draft.clearMeetingLink}
                    aria-invalid={Boolean(errors.meetingLink)}
                    aria-describedby="session-meeting-help session-meeting-error"
                    onChange={(event) => update({ meetingLink: event.target.value })}
                />
                <span id="session-meeting-help" className="text-xs text-ink-500">
                    Use a secure HTTPS meeting link. A blank value keeps the existing link.
                </span>
                <span id="session-meeting-error" className="block text-sm text-rose-700">{errors.meetingLink}</span>
            </label>
            {session && (
                <label className="flex items-center gap-2 text-sm">
                    <input
                        type="checkbox"
                        checked={draft.clearMeetingLink ?? false}
                        onChange={(event) => update({ clearMeetingLink: event.target.checked })}
                    />
                    Remove the existing meeting link
                </label>
            )}
            {errors.clearMeetingLink && <p className="text-sm text-rose-700">{errors.clearMeetingLink}</p>}
            <label className="block">
                <span className="label">Announcement</span>
                <select
                    className="select"
                    value={draft.announcement}
                    aria-invalid={Boolean(errors.announcement)}
                    aria-describedby={errors.announcement ? 'session-announcement-error' : undefined}
                    onChange={(event) => update({ announcement: event.target.value })}
                >
                    <option value="none">Do not send an announcement</option>
                    <option value="students">Enrolled students only</option>
                    <option value="guardians">Enrolled students and guardians with consent</option>
                </select>
                {errors.announcement && (
                    <span id="session-announcement-error" className="text-sm text-rose-700">{errors.announcement}</span>
                )}
            </label>
            {session && (
                <label className="block">
                    <span className="label">Status</span>
                    <select
                        className="select"
                        value={draft.status}
                        aria-invalid={Boolean(errors.status)}
                        aria-describedby={errors.status ? 'session-status-error' : undefined}
                        onChange={(event) => update({ status: event.target.value as ClassStatus })}
                    >
                        <option value="scheduled">Scheduled</option>
                        <option value="held">Completed</option>
                        <option value="cancelled">Cancelled</option>
                    </select>
                    {errors.status && <span id="session-status-error" className="text-sm text-rose-700">{errors.status}</span>}
                </label>
            )}
        </>
    );
}
