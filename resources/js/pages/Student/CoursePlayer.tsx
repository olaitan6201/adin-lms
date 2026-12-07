import { useEffect, useRef, type ReactNode } from 'react';
import { Head, router } from '@inertiajs/react';
import { PlayerCourseProgress, PlayerCourseRail } from '@/components/student/PlayerCourseRail';
import { PlayerLessonCard } from '@/components/student/PlayerLessonCard';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { Lesson, Material } from '@/components/learning/contracts';
import type { StudentCoursePlayerProps } from '@/types/student/course-player';

const OFFLINE_NOTE = 'Downloaded resources stay available offline. Uploaded work and examination responses always need a connection.';
const NO_LESSONS_TITLE = 'This course has no lessons yet';
const NO_LESSONS_BODY = 'The lecturer publishes lessons here. Your course, its lessons and your progress appear as they are released.';
const NOTHING_OPEN_TITLE = 'No lesson is open yet';
const NOTHING_OPEN_BODY = 'Every lesson in this course is still locked. Released lessons are listed in Course content, and one opens here when its turn comes.';

/**
 * A material earns a save affordance only when the release rule let a real file through, which is the same
 * href `MaterialResource` builds for `StudentPlayerResource.downloadHref`. One rule, never a second guess.
 */
export function isSaveableMaterial(material: Material): boolean {
    return material.download_allowed && material.versions.some((version) => version.download !== null);
}

/** No destination, or nothing a device could keep, and the save affordance is absent rather than disabled. */
function offlineHref(lesson: Lesson, href: string | null): string | null {
    if (href === null || lesson.locked || !lesson.materials.some(isSaveableMaterial)) {
        return null;
    }

    return href;
}

/** The page joins the course's own segments; it never computes a percentage of its own. */
function headerDescription(header: StudentCoursePlayerProps['player']['header']): string {
    const segments = [
        header.mode === null ? null : `${header.mode} delivery`,
        header.lecturer,
        `${header.progress}% of the course completed`,
    ];

    return segments.filter((segment) => segment !== null).join(' · ');
}

function headerActions(questionHref: string | null, overview: string): ReactNode[] {
    const actions: ReactNode[] = [];

    if (questionHref !== null) {
        actions.push(
            <Action
                key="question"
                icon="chat"
                href={questionHref}
            >
                Ask a question
            </Action>,
        );
    }

    actions.push(
        <Action
            key="outline"
            icon="list"
            href={overview}
        >
            Course outline
        </Action>,
    );

    return actions;
}

/** A `#lesson-{uuid}` only opens when this course released that lesson, so a stray value cannot loop. */
function hashedLesson(lessons: Lesson[]): string | null {
    const id = /^#lesson-([a-f0-9-]{36})$/.exec(window.location.hash)?.[1];

    return id === undefined || !lessons.some((lesson) => lesson.id === id) ? null : id;
}

/** A column with nothing to read takes one quiet card; the grid never wraps a hollow panel. */
function SilentCard({ icon, title, description }: {
    icon: string;
    title: string;
    description: string;
}) {
    return (
        <Card bodyClassName="p-0">
            <EmptyState
                icon={icon}
                title={title}
                description={description}
            />
        </Card>
    );
}

export default function CoursePlayer({ base, title, overview, lessons, player }: StudentCoursePlayerProps) {
    const reader = useRef<HTMLDivElement>(null);
    const opened = useRef(false);
    const { activities, currentId, header, meters, next, previous, questionHref, resources, updatedLabel } = player;
    const current = lessons.find((lesson) => lesson.id === currentId) ?? null;
    const heading = current === null ? title : current.title;
    const eyebrow = current === null ? header.code : `${header.code} · Lesson ${current.position}`;

    /**
     * The deep-link target is read at the moment the hash changes rather than captured when the listener was
     * built, so an in-place lesson refresh never re-subscribes. See the listener effect below. Refs are
     * written from an effect, never during render.
     */
    const wantedLesson = useRef({ base, currentId, lessons });

    useEffect(() => {
        wantedLesson.current = { base, currentId, lessons };
    }, [base, currentId, lessons]);

    // One listener for the life of the page: its inputs arrive through the ref above, so the prop identity
    // of the lesson list is never a dependency and a refresh cannot re-run the visit it just answered.
    useEffect(() => {
        function openHashedLesson() {
            const { base: path, currentId: open, lessons: listed } = wantedLesson.current;
            const wanted = hashedLesson(listed);

            if (wanted !== null && wanted !== open) {
                router.visit(`${path}?lesson=${wanted}#lesson-${wanted}`);
            }
        }

        openHashedLesson();
        window.addEventListener('hashchange', openHashedLesson);

        return () => {
            window.removeEventListener('hashchange', openHashedLesson);
        };
    }, []);

    useEffect(() => {
        if (!opened.current) {
            opened.current = true;

            return;
        }

        reader.current?.focus({ preventScroll: true });
    }, [currentId]);

    return (
        <main>
            <Head title={heading} />
            <PageHeader
                eyebrow={eyebrow}
                title={heading}
                description={headerDescription(header)}
                actions={headerActions(questionHref, overview)}
            />
            <div className="space-y-5">
                {lessons.length === 0 && (
                    <SilentCard
                        icon="book"
                        title={NO_LESSONS_TITLE}
                        description={NO_LESSONS_BODY}
                    />
                )}
                {lessons.length > 0 && (
                    <div className="grid grid-cols-1 gap-5 lg:grid-cols-[330px_minmax(0,1fr)]">
                        <div className="min-w-0 space-y-5 lg:sticky lg:top-4 lg:max-h-[calc(100vh-2rem)] lg:self-start lg:overflow-y-auto">
                            <PlayerCourseRail
                                base={base}
                                lessons={lessons}
                                currentId={currentId}
                            />
                            <PlayerCourseProgress meters={meters} />
                        </div>
                        <div
                            ref={reader}
                            id={current === null ? undefined : `lesson-${current.id}`}
                            className="course-reading min-w-0"
                            tabIndex={-1}
                        >
                            {current === null ? (
                                <SilentCard
                                    icon="lock"
                                    title={NOTHING_OPEN_TITLE}
                                    description={NOTHING_OPEN_BODY}
                                />
                            ) : (
                                <PlayerLessonCard
                                    base={base}
                                    lesson={current}
                                    lessons={lessons}
                                    activities={activities}
                                    resources={resources}
                                    previous={previous}
                                    next={next}
                                    updatedLabel={updatedLabel}
                                    offlineHref={offlineHref(current, player.offlineHref)}
                                />
                            )}
                        </div>
                    </div>
                )}
                <Note tone="sky">{OFFLINE_NOTE}</Note>
            </div>
        </main>
    );
}
