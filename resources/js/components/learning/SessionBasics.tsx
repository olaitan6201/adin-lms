import type { ClassSession, SessionDraft } from '@/types/learning/study';
import type { OfferingScope } from '@/types/learning/classroom';
import { SearchableSelect } from '@/components/forms/SearchableSelect';

export type SessionFieldsProps = {
    session?: ClassSession;
    draft: SessionDraft;
    update: (changes: Partial<SessionDraft>) => void;
    errors: Record<string, string>;
};

export function SessionBasics({ session, draft, update, errors, offeringLookup, offeringScope }: SessionFieldsProps & {
    offeringLookup?: string;
    offeringScope?: OfferingScope | null;
}) {
    return (
        <>
            <label className="block">
                <span className="label">
                    Title <span aria-hidden="true" className="required-mark">*</span>
                </span>
                <input
                    required
                    maxLength={191}
                    pattern=".*\S.*"
                    className="input"
                    value={draft.title}
                    aria-invalid={Boolean(errors.title)}
                    aria-describedby={errors.title ? 'session-title-error' : undefined}
                    onChange={(event) => update({ title: event.target.value })}
                />
                {errors.title && <span id="session-title-error" className="text-sm text-rose-700">{errors.title}</span>}
            </label>
            {offeringScope && !session ? (
                <>
                    <label className="block">
                        <span className="label">Course</span>
                        <input className="input" readOnly value={offeringScope.label} />
                    </label>
                    <input type="hidden" name="offering" value={offeringScope.id} />
                </>
            ) : offeringLookup && !session ? (
                <SearchableSelect
                    href={offeringLookup}
                    name="offering"
                    label="Course"
                    error={errors.offering}
                    required
                />
            ) : (
                <label className="block">
                    <span className="label">Course</span>
                    <input
                        required
                        className="input"
                        readOnly={Boolean(session)}
                        value={draft.course}
                        aria-invalid={Boolean(errors.offering)}
                        aria-describedby={errors.offering ? 'session-offering-error' : undefined}
                        onChange={(event) => update({ course: event.target.value })}
                    />
                    {errors.offering && (
                        <span id="session-offering-error" className="text-sm text-rose-700">{errors.offering}</span>
                    )}
                </label>
            )}
            <div className="grid grid-cols-1 gap-3 sm:grid-cols-2">
                <label className="block">
                    <span className="label">
                        Date <span aria-hidden="true" className="required-mark">*</span>
                    </span>
                    <input
                        required
                        className="input"
                        type="date"
                        value={draft.date}
                        aria-invalid={Boolean(errors.date)}
                        aria-describedby={errors.date ? 'session-date-error' : undefined}
                        onChange={(event) => update({ date: event.target.value })}
                    />
                    {errors.date && <span id="session-date-error" className="text-sm text-rose-700">{errors.date}</span>}
                </label>
                <label className="block">
                    <span className="label">
                        Start time <span aria-hidden="true" className="required-mark">*</span>
                    </span>
                    <input
                        required
                        className="input"
                        type="time"
                        value={draft.start}
                        aria-invalid={Boolean(errors.start)}
                        aria-describedby={errors.start ? 'session-start-error' : undefined}
                        onChange={(event) => update({ start: event.target.value })}
                    />
                    {errors.start && <span id="session-start-error" className="text-sm text-rose-700">{errors.start}</span>}
                </label>
            </div>
            <label className="block">
                <span className="label">Duration</span>
                <select
                    className="select"
                    value={draft.duration}
                    aria-invalid={Boolean(errors.duration)}
                    aria-describedby={errors.duration ? 'session-duration-error' : undefined}
                    onChange={(event) => update({ duration: event.target.value })}
                >
                    {Array.from(new Set([draft.duration, '60 min', '90 min', '120 min'])).map((duration) => (
                        <option key={duration} value={duration}>{duration}</option>
                    ))}
                </select>
                {errors.duration && (
                    <span id="session-duration-error" className="text-sm text-rose-700">{errors.duration}</span>
                )}
            </label>
        </>
    );
}
