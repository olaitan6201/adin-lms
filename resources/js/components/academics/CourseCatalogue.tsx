import { Link, router } from '@inertiajs/react';
import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { openTarget, placement, requirementBadge, stateBadge } from './CatalogueCells';
import { CourseDefinitionDrawer } from './CourseDefinitionDrawer';
import { NewCourseDrawer } from './NewCourseDrawer';
import { RegistryPanel, RegistryTable } from './RegistryPanel';
import type { AcademicCoreProps } from './academicCoreTypes';

type CatalogueProps = Pick<
    AcademicCoreProps,
    'courses' | 'course' | 'departments' | 'levels' | 'edit' | 'approve' | 'curriculum'
> & {
    workspace: string;
    actions: Pick<AcademicCoreProps['actions'], 'courseStore' | 'revisionStore' | 'revisions' | 'definitions'>;
};

export function CourseCatalogue({ workspace, courses, course, departments, levels, edit, approve, curriculum, actions }: CatalogueProps) {
    const [adding, setAdding] = useState(false);
    const selected = courses.find((entry) => entry.id === course?.id) ?? null;

    function closeCourse() {
        const query: Record<string, string> = { section: 'catalogue' };
        if (curriculum) {
            query.curriculum = curriculum.id;
        }
        router.get(workspace, query, { preserveScroll: true, preserveState: true, replace: true });
    }

    return (
        <RegistryPanel
            id="course-catalogue"
            title="Course catalogue"
            subtitle="Approved and draft course definitions with credit units, prerequisites and level placement"
            actions={
                <div className="flex flex-wrap items-center justify-end gap-2">
                    <Badge tone="slate">{`${courses.length} courses`}</Badge>
                    {edit && (
                        <Action
                            icon="plus"
                            size="sm"
                            variant="primary"
                            onClick={() => setAdding(true)}
                        >
                            Add course
                        </Action>
                    )}
                </div>
            }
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
                                    href={openTarget(workspace, entry.id, curriculum?.id)}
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
            {course && selected && (
                <CourseDefinitionDrawer
                    entry={selected}
                    course={course}
                    levels={levels}
                    edit={edit}
                    approve={approve}
                    actions={actions}
                    close={closeCourse}
                />
            )}
            {adding && (
                <NewCourseDrawer
                    departments={departments}
                    action={actions.courseStore}
                    close={() => setAdding(false)}
                />
            )}
        </RegistryPanel>
    );
}
