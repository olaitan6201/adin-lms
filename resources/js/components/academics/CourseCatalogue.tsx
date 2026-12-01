import { Link, router, usePage } from '@inertiajs/react';
import { useState } from 'react';
import { Badge } from '@/components/ui/data-display/Badge';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { drawerTarget, placement, requirementBadge, stateBadge } from './CatalogueCells';
import { CourseDefinitionDrawer } from './CourseDefinitionDrawer';
import { focusAfterRegistryNavigation } from './registryFocus';
import { RegistryPanel, RegistryTable } from './RegistryPanel';
import type { AcademicCoreProps } from './academicCoreTypes';

type CatalogueProps = Pick<
    AcademicCoreProps,
    'courses' | 'course' | 'course_total' | 'course_pagination'
>;

export function CourseCatalogue({ courses, course, course_total, course_pagination }: CatalogueProps) {
    const { url } = usePage<{ url: string }>();
    const [pending, setPending] = useState(false);
    const selected = courses.find((entry) => entry.id === course?.id) ?? null;
    const { previous, next } = course_pagination;

    function closeCourse() {
        router.visit(drawerTarget(url, null), {
            only: ['course'],
            preserveScroll: true,
            preserveState: true,
        });
    }

    function focusHeading() {
        focusAfterRegistryNavigation('course-catalogue');
    }

    const start = () => setPending(true);
    const finish = () => setPending(false);

    return (
        <RegistryPanel
            id="course-catalogue"
            headingId="course-catalogue"
            title="Course catalogue"
            subtitle="Approved and draft course definitions with credit units, prerequisites and level placement"
            actions={<Badge tone="slate">{`${course_total.toLocaleString()} courses`}</Badge>}
        >
            {courses.length === 0 && (
                <p className="text-sm text-muted-foreground">No course identities have been recorded yet.</p>
            )}
            {courses.length > 0 && (
                <RegistryTable
                    title="Course catalogue"
                    columns={['Code', 'Title', 'Units', 'Level', 'Type', 'Prerequisite', 'State', { label: '', width: '90px' }]}
                >
                    {courses.map((entry) => (
                        <tr key={entry.id}>
                            <td className="font-mono text-[12px] font-medium text-ink-700">{entry.code}</td>
                            <td className="font-medium text-ink-800">{entry.title ?? 'Untitled course'}</td>
                            <td className="tnum text-[13px]">{entry.units ?? '—'}</td>
                            <td className="text-[13px] text-ink-500">{placement(entry)}</td>
                            <td>{requirementBadge(entry)}</td>
                            <td className="text-[13px] text-ink-500">{entry.prerequisite ?? '-'}</td>
                            <td>{stateBadge(entry)}</td>
                            <td className="text-right">
                                <Link
                                    href={drawerTarget(url, entry.id)}
                                    only={['course']}
                                    preserveScroll
                                    preserveState
                                    aria-label={`Open ${entry.code}`}
                                    className="btn btn-outline btn-sm"
                                >
                                    Open
                                </Link>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
            {(previous || next) && (
                <Pagination>
                    <PaginationContent>
                        {previous && (
                            <PaginationItem>
                                <PaginationPrevious
                                    href={previous}
                                    only={['courses', 'course_pagination']}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {next && (
                            <PaginationItem>
                                <PaginationNext
                                    href={next}
                                    only={['courses', 'course_pagination']}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                    onSuccess={focusHeading}
                                />
                            </PaginationItem>
                        )}
                        {pending && <li role="status">Loading page…</li>}
                    </PaginationContent>
                </Pagination>
            )}
            {course && selected && (
                <CourseDefinitionDrawer
                    entry={selected}
                    course={course}
                    close={closeCourse}
                />
            )}
        </RegistryPanel>
    );
}
