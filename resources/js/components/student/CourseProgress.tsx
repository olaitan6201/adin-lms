import type { ReactNode } from 'react';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Meter } from '@/components/learning/Parts';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { StudentCourseRow } from '@/types/student/overview';

const COLUMNS = ['Course', 'Progress', 'Lessons', ''];
const TABLE_LABEL = 'Your registered courses';

function allCoursesAction(href: string | null) {
    if (href === null) {
        return undefined;
    }

    return (
        <Action
            icon="external"
            variant="ghost"
            size="sm"
            href={href}
        >
            All courses
        </Action>
    );
}

/** The bare "Continue" needs the course code in its name because the rows sit side by side. */
function courseCells(courses: readonly StudentCourseRow[]): ReactNode[][] {
    return courses.map((course) => [
        <div
            key="course"
            className="min-w-0"
        >
            <p className="truncate font-medium text-ink-800">{course.title}</p>
            <p className="truncate font-mono text-[11px] text-ink-500">{course.code}</p>
        </div>,
        <div
            key="progress"
            className="w-32"
        >
            <Meter
                value={course.progress}
                showValue
            />
        </div>,
        <Badge key="lessons" tone="slate">
            {course.lessonsCompleted} / {course.lessonsTotal} lessons
        </Badge>,
        <div
            key="action"
            className="flex justify-end"
        >
            <Action
                size="sm"
                href={course.href}
                aria-label={`Continue ${course.code}`}
            >
                Continue
            </Action>
        </div>,
    ]);
}

function coursesBody(courses: readonly StudentCourseRow[]) {
    if (courses.length === 0) {
        return (
            <EmptyState
                icon="book"
                title="No courses are registered for you this semester"
                description="Registration is recorded by your faculty. A course, its lessons and its progress appear here once your registration exists."
            />
        );
    }

    return (
        <Table
            columns={COLUMNS}
            rows={courseCells(courses)}
            rowKeys={courses.map((course) => course.id)}
            caption={TABLE_LABEL}
            scrollLabel={TABLE_LABEL}
        />
    );
}

export function CourseProgress({ courses, subtitle, href }: {
    courses: readonly StudentCourseRow[];
    subtitle: string;
    href: string | null;
}) {
    return (
        <Section
            title="My courses"
            subtitle={subtitle}
            actions={allCoursesAction(href)}
        >
            {coursesBody(courses)}
        </Section>
    );
}
