import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { GradebookHistory } from '@/components/assessments/admin/GradebookHistory';
import { GradebookPolicy } from '@/components/assessments/admin/GradebookPolicy';
import { GradebookSheet } from '@/components/assessments/admin/GradebookSheet';
import { GradebookStanding } from '@/components/assessments/admin/GradebookStanding';
import { useGradebookSheet } from '@/components/assessments/admin/useGradebookSheet';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { GradebookDeskData, GradebookStage } from '@/types/assessments/gradebookDesk';

export default function AdminGradebook({
    course,
    policy,
    columns,
    rows,
    counts,
    history,
    routes,
}: GradebookDeskData) {
    const [tab, setTab] = useState(0);
    const sheet = useGradebookSheet(course?.label ?? 'gradebook', columns, rows);

    function openCourse(option: ReferenceOption | null) {
        if (option === null) {
            return;
        }

        router.get(routes.page, { offering: option.value }, { preserveScroll: true });
    }

    function clearCourse() {
        router.get(routes.page, {}, { preserveScroll: true });
    }

    function showStage(stage: GradebookStage) {
        sheet.setStage(stage);
        setTab(0);
    }

    return (
        <div className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Results"
                title="Gradebook"
                description="Weights, recorded marks and the standing of every computed result for a course offering, read from the gradebook the marks were recorded against."
            />
            <Card
                title="Course offering"
                subtitle="Only offerings with a gradebook are listed."
                bodyClassName="flex flex-wrap items-end gap-3"
            >
                <div className="min-w-0 flex-1">
                    <SearchableSelect
                        href={routes.offerings}
                        name="offering"
                        label="Find a course"
                        hint="Search by course code, course title or offering reference."
                        initialValue={course?.id}
                        initialLabel={course?.label}
                        onSelect={openCourse}
                    />
                </div>
                {course !== null && (
                    <Action size="sm" variant="ghost" onClick={clearCourse}>
                        Clear
                    </Action>
                )}
            </Card>
            {course === null || policy === null ? (
                <Note>
                    Choose a course offering to read its score sheet, the standing of each result and the recorded
                    change history. Nothing is edited here: marks are recorded by the marker and released from the
                    moderation page.
                </Note>
            ) : (
                <>
                    <Sections
                        labels={['Score sheet', 'Result workflow', 'Weights and rubric', 'Change history']}
                        active={tab}
                        change={setTab}
                    />
                    {tab === 0 && (
                        <GradebookSheet
                            subtitle={`${course.session} · reference ${course.reference}`}
                            columns={columns}
                            rows={sheet.visible}
                            stage={sheet.stage}
                            changeStage={sheet.setStage}
                            term={sheet.term}
                            changeTerm={sheet.setTerm}
                            download={sheet.download}
                        />
                    )}
                    {tab === 1 && (
                        <GradebookStanding counts={counts} active={sheet.stage} choose={showStage} />
                    )}
                    {tab === 2 && <GradebookPolicy policy={policy} />}
                    {tab === 3 && <GradebookHistory entries={history} />}
                    <Note amber>
                        Published results are immutable in place. A correction is recorded as a new approved version
                        with its own reason and audit trail.
                    </Note>
                </>
            )}
        </div>
    );
}
