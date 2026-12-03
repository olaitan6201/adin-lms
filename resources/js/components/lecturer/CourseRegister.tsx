import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Progress } from '@/components/registry/RecordMeasures';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerCourseRow } from '@/types/lecturer/overview';

/** The mono line under a course title; a term is only shown when the record has one. */
function courseContext(course: LecturerCourseRow): string {
    if (!course.term) {
        return course.code;
    }

    return `${course.code} · ${course.term}`;
}

function completionCell(completion: number | null): ReactNode {
    if (completion === null) {
        return <span className="text-[13px] text-ink-500">Not available</span>;
    }

    return <Progress n={completion} />;
}

function courseCells(courses: readonly LecturerCourseRow[], openable: boolean): ReactNode[][] {
    return courses.map((course) => {
        const cells: ReactNode[] = [
            <div key="course" className="min-w-0">
                <p className="font-medium text-ink-800">{course.title}</p>
                <p className="font-mono text-[11px] text-ink-400">{courseContext(course)}</p>
            </div>,
            <span key="students" className="tnum text-[13px] text-ink-600">
                {course.enrolled}
            </span>,
            course.mode ? (
                <Badge key="mode" tone="slate">
                    {course.mode}
                </Badge>
            ) : (
                <span key="mode" className="text-[13px] text-ink-500">
                    Not recorded
                </span>
            ),
            <span key="completion">{completionCell(course.completion)}</span>,
        ];

        if (openable) {
            cells.push(
                course.openHref ? (
                    <Action
                        key="open"
                        href={course.openHref}
                        size="sm"
                        aria-label={`Open ${course.code}`}
                    >
                        Open
                    </Action>
                ) : (
                    <span key="open" />
                ),
            );
        }

        return cells;
    });
}

export function CourseRegister({ courses, href }: { courses: readonly LecturerCourseRow[]; href: string | null }) {
    const openable = courses.some((course) => course.openHref !== null);
    const columns = openable
        ? ['Course', 'Students', 'Mode', 'Completion', 'Action']
        : ['Course', 'Students', 'Mode', 'Completion'];

    return (
        <Section
            title="My courses"
            subtitle="Allocated to you for this semester"
            actions={
                href ? (
                    <Action
                        icon="external"
                        variant="ghost"
                        size="sm"
                        href={href}
                    >
                        All courses
                    </Action>
                ) : undefined
            }
        >
            {courses.length === 0 ? (
                <EmptyState
                    icon="book"
                    title="No courses are allocated to you this semester"
                    description="Teaching allocations are recorded by your department. A course, its enrolment and its completion appear here once an allocation exists."
                />
            ) : (
                <Table
                    columns={columns}
                    rows={courseCells(courses, openable)}
                    rowKeys={courses.map((course) => course.id)}
                    caption="Your allocated courses"
                    scrollLabel="Your allocated courses"
                />
            )}
        </Section>
    );
}
