import { useEffect, useState } from 'react';
import { Head, router } from '@inertiajs/react';
import { GradebookHistory } from '@/components/assessments/admin/GradebookHistory';
import { Sections } from '@/components/assessments/Sections';
import { GradebookPublish } from '@/components/lecturer/gradebook/GradebookPublish';
import { GradebookSetupPanel } from '@/components/lecturer/gradebook/GradebookSetupPanel';
import { GradebookSheet } from '@/components/lecturer/gradebook/GradebookSheet';
import { WeightsPanel } from '@/components/lecturer/gradebook/WeightsPanel';
import { WorkflowPanel } from '@/components/lecturer/gradebook/WorkflowPanel';
import { downloadScoreSheet } from '@/components/lecturer/gradebook/downloadScoreSheet';
import { matchesStage, matchesTerm } from '@/components/lecturer/gradebook/sheetFilters';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { BackLink } from '@/components/ui/navigation/BackLink';
import type {
    LecturerGradebookData,
    LecturerGradebookStage,
} from '@/types/lecturer/gradebook';

const TABS = ['Score sheet', 'Weights and rubric', 'Moderation and approval', 'History'];
const DESCRIPTION = 'Enter scores, moderate them and submit them for approval before any result is released.';
const NOTE = 'Published results are immutable in place. Any correction is applied as an approved version with its own reason and audit trail.';
const HISTORY = 'Every change keeps the previous value, the reason and the author';

export default function LecturerGradebookPage({
    course,
    sheet,
    policy,
    history,
    release,
    setup,
    capabilities,
    routes,
    workspace,
    flash,
}: LecturerGradebookData) {
    const [tab, setTab] = useState(0);
    const [stage, setStage] = useState<LecturerGradebookStage | ''>('');
    const [term, setTerm] = useState('');
    const visible = sheet.rows.filter((row) => matchesStage(row, stage) && matchesTerm(row, term));
    const publish = capabilities.publish ? routes.publish : null;

    useEffect(() => {
        if (!flash) {
            return;
        }

        toast(flash);
        router.replaceProp('flash', null);
    }, [flash]);

    function chooseStage(next: LecturerGradebookStage) {
        setStage(next);
        setTab(0);
    }

    function downloadAll() {
        downloadScoreSheet(course, sheet.headings, sheet.rows);
    }

    function downloadVisible() {
        downloadScoreSheet(course, sheet.headings, visible, '-filtered');
    }

    return (
        <main className="assessment-view space-y-5">
            <Head title="Gradebook" />
            {workspace && <BackLink href={workspace}>Workspace</BackLink>}
            <PageHeader
                eyebrow="Results"
                title="Gradebook"
                description={DESCRIPTION}
                actions={
                    <>
                        <Action
                            icon="sheet"
                            onClick={downloadAll}
                            disabled={sheet.rows.length === 0}
                        >
                            Result sheet
                        </Action>
                        <GradebookPublish
                            offering={course.id}
                            publish={publish}
                            release={release}
                        />
                    </>
                }
            />
            {policy === null && (
                <Note>
                    {setup === null
                        ? 'No gradebook has been set up for this course. The score sheet appears once the assessment items and grading policy are recorded.'
                        : 'No gradebook has been set up for this course yet. Enable the components assessed in this course and set their percentages below; saving locks them for the course.'}
                </Note>
            )}
            {policy === null && setup !== null && routes.activate !== null && (
                <GradebookSetupPanel setup={setup} activate={routes.activate} />
            )}
            {policy !== null && (
                <>
                    <Sections labels={TABS} active={tab} change={setTab} />
                    {tab === 0 && (
                        <GradebookSheet
                            sheet={sheet}
                            rows={visible}
                            stage={stage}
                            term={term}
                            changeStage={setStage}
                            changeTerm={setTerm}
                            download={downloadVisible}
                            importUrl={routes.import}
                            publish={
                                <GradebookPublish
                                    offering={course.id}
                                    publish={publish}
                                    release={release}
                                    compact
                                />
                            }
                        />
                    )}
                    {tab === 1 && <WeightsPanel policy={policy} />}
                    {tab === 2 && (
                        <WorkflowPanel counts={sheet.counts} active={stage} choose={chooseStage} />
                    )}
                    {tab === 3 && (
                        <GradebookHistory entries={history} subtitle={HISTORY} />
                    )}
                </>
            )}
            <Note amber>{NOTE}</Note>
            <Toaster />
        </main>
    );
}
