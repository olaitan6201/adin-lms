import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Progress } from '@/components/registry/RecordMeasures';
import { ActionMenu, type ActionItem } from '@/components/ui/controls/ActionMenu';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerCourseListRow } from '@/types/lecturer/courses';
import { stateTones } from '@/types/registry/delivery';

/** The mono line under a course title; a term is only shown when the record has one. */
function courseContext(course: LecturerCourseListRow): string {
    if (!course.term) {
        return course.code;
    }

    return `${course.code} · ${course.term}`;
}

function completionCell(row: LecturerCourseListRow): ReactNode {
    if (row.completion === null) {
        return <span className="text-[13px] text-ink-500">Not available</span>;
    }

    return (
        <Progress
            n={row.completion}
            label={`${row.code} learner progress`}
        />
    );
}

function modeCell(mode: string | null): ReactNode {
    if (!mode) {
        return <span className="text-[13px] text-ink-500">Not recorded</span>;
    }

    return <Badge tone="slate">{mode}</Badge>;
}

/** One record's entry points behind a single Actions button, so the row stays readable. */
function rowActions(row: LecturerCourseListRow): ActionItem[] {
    const items: ActionItem[] = [];

    if (row.classroomHref !== null) {
        items.push({
            label: 'Live classroom',
            icon: 'video',
            href: row.classroomHref,
        });
    }

    if (row.openHref !== null) {
        items.push({
            label: 'Workspace',
            icon: 'dashboard',
            href: row.openHref,
        });
    }

    items.push({
        label: 'Assignments',
        icon: 'clipboard',
        href: row.assignmentsHref,
    });

    return items;
}

function actionCell(row: LecturerCourseListRow): ReactNode {
    return <ActionMenu items={rowActions(row)} />;
}

function courseCells(rows: readonly LecturerCourseListRow[], openable: boolean): ReactNode[][] {
    const cells = rows.map((row) => [
        <div key="course" className="min-w-0">
            <p className="font-medium text-ink-800">{row.title}</p>
            <p className="font-mono text-[11px] text-ink-400">{courseContext(row)}</p>
        </div>,
        <span key="students" className="tnum text-[13px] text-ink-600">
            {row.enrolled}
        </span>,
        <span key="mode">{modeCell(row.mode)}</span>,
        <Badge key="state" tone={stateTones[row.state]}>
            {row.stateLabel}
        </Badge>,
        <span key="progress">{completionCell(row)}</span>,
    ]);

    if (!openable) {
        return cells;
    }

    return cells.map((rowCells, index) => [
        ...rowCells,
        <span key="actions">{actionCell(rows[index])}</span>,
    ]);
}

type AllocatedCoursesProps = {
    courses: readonly LecturerCourseListRow[];
    semester: string | null;
    counts: { courses: number; students: number };
    courseBadge: string;
    studentBadge: string;
    progressBasis: string;
};

/** The count badges are additive context; a zero count reads as noise above its empty state. */
function countBadges(counts: { courses: number; students: number }, courseBadge: string, studentBadge: string) {
    if (counts.courses === 0) {
        return undefined;
    }

    return (
        <>
            <Badge tone="emerald">{courseBadge}</Badge>
            {counts.students > 0 && <Badge tone="slate">{studentBadge}</Badge>}
        </>
    );
}

export function AllocatedCourses({ courses, semester, counts, courseBadge, studentBadge, progressBasis }: AllocatedCoursesProps) {
    const openable = courses.some((course) => course.openHref !== null || course.classroomHref !== null);
    const columns = openable
        ? ['Course', 'Students', 'Mode', 'State', 'Learner progress', '']
        : ['Course', 'Students', 'Mode', 'State', 'Learner progress'];

    return (
        <Section
            title="Allocated courses"
            subtitle={semester ?? 'All your teaching allocations'}
            actions={countBadges(counts, courseBadge, studentBadge)}
        >
            {courses.length === 0 ? (
                <EmptyState
                    icon="book"
                    title="No courses are allocated to you this semester"
                    description="Teaching allocations are recorded by your institution. A course appears here once it is allocated to you."
                />
            ) : (
                <div>
                    <Table
                        columns={columns}
                        rows={courseCells(courses, openable)}
                        rowKeys={courses.map((course) => course.id)}
                        caption="Your allocated courses"
                        scrollLabel="Your allocated courses"
                    />
                    <p className="mt-3 text-xs leading-relaxed text-ink-500">{progressBasis}</p>
                </div>
            )}
        </Section>
    );
}
