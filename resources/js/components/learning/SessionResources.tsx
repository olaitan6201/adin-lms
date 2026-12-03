import { Link } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Section } from '@/components/registry/Section';
import type { ClassSession } from '@/types/learning/study';
import type { SessionFieldsProps } from './SessionBasics';
import { SessionQuestionsButton } from './SessionQuestionsButton';

/** The content link carries the linked resource title as its search term, so the summary can name it. */
function recordingSummary(session: ClassSession): string {
    if (!session.recordingUrl) {
        return 'No recording or material linked';
    }

    const title = new URL(session.recordingUrl, 'http://localhost').searchParams.get('q');

    return title ?? 'Recording or material linked';
}

export function SessionResources({ session, draft, update, errors, openAttendance }: SessionFieldsProps & {
    openAttendance?: (session: ClassSession) => void;
}) {
    if (!session) {
        return null;
    }

    const ended = session.state === 'completed';

    return (
        <>
            {ended && (
                <Section
                    title="Recording or asynchronous material"
                    summary={recordingSummary(session)}
                    invalid={Boolean(errors.recordingMaterialId)}
                >
                    <div className="space-y-3">
                        {session.recordingLookup && (
                            <SearchableSelect
                                href={session.recordingLookup}
                                name="recordingMaterialId"
                                label="Existing recording or resource"
                                hint="Search resources in this course offering. Clear the selection to remove the association."
                                error={errors.recordingMaterialId}
                                initialValue={draft.recordingMaterialId ?? undefined}
                                initialLabel={draft.recordingMaterialId ? 'Current associated resource' : undefined}
                                onSelect={(option) => update({ recordingMaterialId: option?.value ?? null })}
                            />
                        )}
                        <div className="flex flex-wrap gap-3 text-sm">
                            {session.recordingUrl && (
                                <Link className="underline" href={session.recordingUrl}>Open recording or resource</Link>
                            )}
                            {session.contentUrl && (
                                <Link className="underline" href={session.contentUrl}>Manage course material</Link>
                            )}
                        </div>
                        {!session.recordingUrl && (
                            <p className="text-sm text-ink-500">No recording or material is linked to this session.</p>
                        )}
                    </div>
                </Section>
            )}
            <Section
                title="Attendance and questions"
                summary="Register and questions"
            >
                <div className="space-y-3">
                    <p className="text-sm text-ink-500">
                        Attendance is recorded in the class register, not inferred from meeting or question activity.
                    </p>
                    {session.details?.checkin && <p className="text-sm">{session.details.checkin}</p>}
                    <div className="flex flex-wrap gap-2">
                        {session.attendanceDataUrl && (
                            <button
                                type="button"
                                className="btn btn-outline btn-sm"
                                aria-haspopup="dialog"
                                aria-label={`Open attendance register: ${session.title}`}
                                onClick={() => openAttendance?.(session)}
                            >
                                Open attendance register
                            </button>
                        )}
                        {session.attendanceUrl && (
                            <Link className="btn btn-outline btn-sm" href={session.attendanceUrl}>
                                Open attendance history
                            </Link>
                        )}
                        {session.questionsUrl && (
                            <SessionQuestionsButton url={session.questionsUrl} title={session.title} />
                        )}
                    </div>
                </div>
            </Section>
        </>
    );
}
