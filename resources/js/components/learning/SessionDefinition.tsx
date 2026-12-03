import { useState } from 'react';
import { Card } from '@/components/ui/layout/Card';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ClassSession, SessionDraft } from '@/types/learning/study';

const announcementOptions = ['Send to enrolled students and to guardians with consent', 'Enrolled students only'];

export function SessionDefinition({ session, save, offeringLookup, persisted }: {
    session?: ClassSession;
    save: (draft: SessionDraft) => void;
    offeringLookup?: string;
    persisted?: boolean;
}) {
    const [draft, setDraft] = useState<SessionDraft>(() => ({
        title: session?.title ?? '',
        course: session?.course ?? '',
        date: session?.details?.date ?? '',
        start: session?.details?.start ?? '',
        duration: session?.duration ?? '60 min',
        meetingLink: session?.details?.meetingLink ?? '',
        announcement: session?.details?.announcement ?? announcementOptions[0],
    }));
    function update(field: keyof SessionDraft, value: string) {
        setDraft((current) => ({ ...current, [field]: value }));
    }

    function submit(event: React.FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const offering = String(data.get('offering') ?? '');
        save({
            ...draft,
            title: draft.title.trim(),
            course: draft.course.trim(),
            offering: offering === '' ? undefined : offering,
        });
    }

    return (
        <Card title="Session definition">
            <form
                id="classroom-definition"
                className="space-y-3"
                onSubmit={submit}
            >
                <p className="text-sm">
                    {persisted
                        ? 'Saving records the session and its meeting link. No announcement is sent.'
                        : 'Saved changes stay on this page until you leave or reload. No announcement is sent.'}
                </p>
                <label className="block">
                    <span className="label">
                        Title
                        <span aria-hidden="true" className="required-mark">*</span>
                    </span>
                    <input
                        required
                        pattern=".*\S.*"
                        className="input"
                        value={draft.title}
                        onChange={(e) => update('title', e.target.value)}
                    />
                </label>
                {offeringLookup && !session ? (
                    <SearchableSelect
                        href={offeringLookup}
                        name="offering"
                        label="Course"
                        required
                    />
                ) : (
                    <label className="block">
                        <span className="label">
                            Course
                            <span aria-hidden="true" className="required-mark">*</span>
                        </span>
                        <input
                            required
                            pattern=".*\S.*"
                            className="input"
                            readOnly={!!session}
                            value={draft.course}
                            onChange={(e) => update('course', e.target.value)}
                        />
                    </label>
                )}
                <div className="grid grid-cols-2 gap-3">
                    <label className="block">
                        <span className="label">
                            Date
                            <span aria-hidden="true" className="required-mark">*</span>
                        </span>
                        <input
                            required
                            className="input"
                            type="date"
                            value={draft.date}
                            onChange={(e) => update('date', e.target.value)}
                        />
                    </label>
                    <label className="block">
                        <span className="label">
                            Start time
                            <span aria-hidden="true" className="required-mark">*</span>
                        </span>
                        <input
                            required
                            className="input"
                            type="time"
                            value={draft.start}
                            onChange={(e) => update('start', e.target.value)}
                        />
                    </label>
                </div>
                <label className="block">
                    <span className="label">Duration</span>
                    <select
                        className="select"
                        value={draft.duration}
                        onChange={(e) => update('duration', e.target.value)}
                    >
                        {[60, 90, 120].map((minutes) => (
                            <option key={minutes} value={`${minutes} min`}>
                                {minutes} minutes
                            </option>
                        ))}
                    </select>
                </label>
                <label className="block">
                    <span className="label">Meeting link</span>
                    <input
                        className="input"
                        readOnly={Boolean(session)}
                        value={draft.meetingLink}
                        onChange={(e) => update('meetingLink', e.target.value)}
                    />
                </label>
                {!persisted && (
                    <label className="block">
                        <span className="label">Announcement</span>
                        <select
                            className="select"
                            value={draft.announcement}
                            onChange={(e) => update('announcement', e.target.value)}
                        >
                            {announcementOptions.map((option) => (
                                <option key={option}>{option}</option>
                            ))}
                        </select>
                    </label>
                )}
            </form>
        </Card>
    );
}
