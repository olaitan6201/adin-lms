import { EntryForm } from '@/components/learning/EntryForm';
import { LearnerTime } from '@/components/calendar/LearnerTime';
import { Manuscript } from '@/components/learning/Manuscript';
import { ResourceReader } from '@/components/learning/ResourceReader';
import { manuscriptBlocks, resourceId } from '@/components/learning/manuscriptBlocks';
import { PlayerActivities, PlayerExternal, PlayerResources, playerExternalReading } from './PlayerLessonSections';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import type { Lesson } from '@/components/learning/contracts';
import type { StudentPlayerActivity, StudentPlayerNeighbour, StudentPlayerResource } from '@/types/student/course-player';

type PlayerLessonCardProps = {
    base: string;
    lesson: Lesson;
    lessons: Lesson[];
    activities: StudentPlayerActivity[];
    resources: StudentPlayerResource[];
    previous: StudentPlayerNeighbour | null;
    next: StudentPlayerNeighbour | null;
    updatedLabel: string | null;
    offlineHref: string | null;
};

/** A finished lesson states what happened instead of offering a control that can no longer act. */
function CompletionRow({ base, lesson }: { base: string; lesson: Lesson }) {
    if (lesson.locked) {
        return null;
    }

    if (lesson.completed_at !== null) {
        return (
            <p className="text-[13px] text-ink-600">
                Completed <LearnerTime instant={lesson.completed_at} />
            </p>
        );
    }

    return <EntryForm action={`${base}/lessons/${lesson.id}/complete`} label="Mark complete" />;
}

/** The ends of the course have one neighbour each and no lesson has none, so a missing side is absent. */
function PlayerPager({ base, previous, next }: {
    base: string;
    previous: StudentPlayerNeighbour | null;
    next: StudentPlayerNeighbour | null;
}) {
    if (previous === null && next === null) {
        return null;
    }

    return (
        <nav className="flex flex-wrap items-center justify-between gap-3" aria-label="Previous and next lesson">
            {previous !== null && (
                <Action
                    href={`${base}?lesson=${previous.id}#lesson-${previous.id}`}
                    aria-label={`Previous lesson — Lesson ${previous.position}: ${previous.title}`}
                >
                    {previous.title}
                </Action>
            )}
            {next !== null && (
                <div className="ml-auto">
                    <Action
                        variant="primary"
                        href={`${base}?lesson=${next.id}#lesson-${next.id}`}
                        aria-label={`Next lesson — Lesson ${next.position}: ${next.title}`}
                    >
                        {next.title}
                    </Action>
                </div>
            )}
        </nav>
    );
}

/** One lesson, one card: the locked lesson gets the lock sentence and nothing else of its unreleased content. */
export function PlayerLessonCard({
    base,
    lesson,
    lessons,
    activities,
    resources,
    previous,
    next,
    updatedLabel,
    offlineHref,
}: PlayerLessonCardProps) {
    const prior = lesson.locked ? lessons.find((item) => item.id === lesson.prerequisite_id) : undefined;
    const blocks = manuscriptBlocks(lesson.body).map(resourceId);
    const embedded = new Set(blocks.filter((id): id is string => id !== undefined));
    const reading = lesson.locked ? null : playerExternalReading(lesson.materials, resources, embedded);
    const listed = lesson.locked ? [] : resources.filter((resource) => !embedded.has(resource.id));
    const hasProse = lesson.body !== null && lesson.body.trim() !== '';
    const released = hasProse || activities.length > 0 || reading !== null || listed.length > 0;
    const length = lesson.duration_minutes === null ? null : ` · ${lesson.duration_minutes} minutes`;

    const material = (id: string) => {
        const attached = lesson.materials.find((item) => item.id === id);

        if (attached === undefined) {
            return null;
        }

        return <ResourceReader key={id} material={attached} />;
    };

    return (
        <Card
            title={`Lesson ${lesson.position} · ${lesson.title}`}
            subtitle={
                <span>
                    <span className="capitalize">{lesson.kind}</span>
                    {length}
                </span>
            }
            actions={
                offlineHref === null ? undefined : (
                    <Action
                        size="sm"
                        icon="download"
                        href={offlineHref}
                    >
                        Offline downloads
                    </Action>
                )
            }
        >
            <div className="space-y-5">
                <div className="max-w-2xl space-y-5">
                    {lesson.locked ? (
                        <p>
                            Locked ·{' '}
                            {prior ? (
                                <>
                                    Complete{' '}
                                    <a className="underline" href={`#lesson-${prior.id}`}>
                                        {prior.title}
                                    </a>{' '}
                                    first.
                                </>
                            ) : (
                                'The required earlier lesson is not currently available.'
                            )}
                        </p>
                    ) : (
                        <>
                            {hasProse && (
                                <Manuscript text={lesson.body} resource={material} />
                            )}
                            <PlayerActivities activities={activities} />
                            {reading !== null && <PlayerExternal reading={reading} />}
                            <PlayerResources resources={listed} />
                            {!released && <p>No material has been released for this lesson yet.</p>}
                        </>
                    )}
                    <CompletionRow base={base} lesson={lesson} />
                </div>
                {(updatedLabel !== null || previous !== null || next !== null) && (
                    <div className="space-y-4 border-t border-ink-100 pt-5">
                        {updatedLabel !== null && <p className="text-[11.5px] text-ink-500">Last updated {updatedLabel}</p>}
                        <PlayerPager base={base} previous={previous} next={next} />
                    </div>
                )}
            </div>
        </Card>
    );
}
