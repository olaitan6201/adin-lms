import { useEffect, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { GradebookHistory } from '@/components/assessments/admin/GradebookHistory';
import { GradebookPolicy } from '@/components/assessments/admin/GradebookPolicy';
import { GradebookPublish } from '@/components/assessments/admin/GradebookPublish';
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
    release,
    routes,
    flash,
}: GradebookDeskData) {
    const [tab, setTab] = useState(0);
    const flashRef = useRef<HTMLParagraphElement>(null);
    const sheet = useGradebookSheet(course?.label ?? 'gradebook', columns, rows);

    useEffect(() => {
        if (!flash) {
            return;
        }

        flashRef.current?.focus();
    }, [flash]);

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
        <main className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Results"
                title="Gradebook"
                description="Weights, scores, moderation and approval, with publication kept under an authorised officer."
                actions={
                    <>
                        <Action
                            icon="sheet"
                            variant="outline"
                            onClick={sheet.download}
                            disabled={!course || columns.length === 0}
                        >
                            Result sheet
                        </Action>
                        <GradebookPublish
                            offering={course?.id ?? ''}
                            publish={routes.publish}
                            release={release}
                        />
                    </>
                }
            />
            {flash && (
                <p
                    ref={flashRef}
                    role="status"
                    tabIndex={-1}
                    className="rounded-xl border border-brand-200 bg-brand-50/70 px-3.5 py-3 text-[13px] leading-relaxed text-brand-900"
                >
                    {flash}
                </p>
            )}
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
                    change history. Marks are recorded by the marker and approved on the moderation page; releasing
                    the whole sheet happens here.
                </Note>
            ) : (
                <>
                    <Sections
                        labels={['Score sheet', 'Weights and rubric', 'Moderation and approval', 'History']}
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
                    {tab === 1 && <GradebookPolicy policy={policy} activate={routes.activate} />}
                    {tab === 2 && (
                        <GradebookStanding counts={counts} active={sheet.stage} choose={showStage} />
                    )}
                    {tab === 3 && <GradebookHistory entries={history} />}
                    <Note amber>
                        Published results are immutable in place. A correction is recorded as a new approved version
                        with its own reason and audit trail.
                    </Note>
                </>
            )}
        </main>
    );
}
