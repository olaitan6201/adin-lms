import { Section } from '@/components/overview/AdminOverviewSection';
import { Action } from '@/components/ui/controls/Action';
import { ProgressRing } from '@/components/ui/data-display/ProgressRing';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentContinueLearning, StudentStudyFigure } from '@/types/student/overview';

/**
 * The card links to the offline library. The server answers null until a lesson in the learner's
 * registered courses has a material marked downloadable, which is a looser test than the register's.
 */
function offlineAction(href: string | null) {
    if (href === null) {
        return null;
    }

    return (
        <Action
            size="sm"
            href={href}
        >
            Offline downloads
        </Action>
    );
}

/** The ring keeps its 96px width and the text column wraps below it on a narrow card. */
function ResumeStrip({ study }: { study: StudentContinueLearning }) {
    return (
        <div className="flex flex-wrap items-center gap-5">
            <ProgressRing
                value={study.progress}
                size={96}
                sublabel={study.code}
            />
            <div className="min-w-[16rem] flex-1">
                <p className="text-[14px] font-semibold text-ink-900">{study.title}</p>
                <p className="mt-1 text-[13px] leading-relaxed text-ink-500">{study.summary}</p>
                <div className="mt-3 flex flex-wrap gap-2">
                    <Action
                        size="sm"
                        variant="primary"
                        href={study.href}
                    >
                        Resume lesson
                    </Action>
                    {offlineAction(study.offlineHref)}
                </div>
            </div>
        </div>
    );
}

/** Borderline figures: lighter than a .kpi, so the strip reads as the card's footer. */
function StudyFigure({ figure }: { figure: StudentStudyFigure }) {
    return (
        <div className="rounded-xl bg-ink-50/70 p-3.5">
            <p className="text-[11px] font-semibold uppercase tracking-wider text-ink-500">{figure.label}</p>
            <p className="mt-1 text-[15px] font-semibold text-ink-900 tnum">{figure.value}</p>
            <p className="mt-0.5 text-[11.5px] text-ink-500">{figure.hint}</p>
        </div>
    );
}

function FigureStrip({ figures }: { figures: readonly StudentStudyFigure[] }) {
    if (figures.length === 0) {
        return null;
    }

    return (
        <div className="grid grid-cols-1 gap-3 border-t border-ink-100 pt-4 sm:grid-cols-3">
            {figures.map((figure) => (
                <StudyFigure
                    key={figure.label}
                    figure={figure}
                />
            ))}
        </div>
    );
}

function studyBody(study: StudentContinueLearning | null) {
    if (study === null) {
        return (
            <EmptyState
                icon="book"
                title="You have no lesson in progress yet"
                description="Open a course and start a lesson, and it appears here with your progress and what is next."
            />
        );
    }

    return (
        <div className="space-y-5">
            <ResumeStrip study={study} />
            <FigureStrip figures={study.figures} />
        </div>
    );
}

export function ContinueLearning({ study }: { study: StudentContinueLearning | null }) {
    return (
        <Section
            title="Continue learning"
            subtitle="The lesson you were last working on"
        >
            {studyBody(study)}
        </Section>
    );
}
