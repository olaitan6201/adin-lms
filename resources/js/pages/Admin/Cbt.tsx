import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { exportSheet } from '@/lib/csv';
import { Sections } from '@/components/assessments/Sections';
import { RecordName } from '@/components/assessments/RecordDetails';
import { BankDrawer } from '@/components/assessments/admin/BankDrawer';
import { CbtSecurityPanel } from '@/components/assessments/admin/CbtSecurityPanel';
import { ExaminationDrawer } from '@/components/assessments/admin/ExaminationDrawer';
import { NewQuestionDrawer } from '@/components/assessments/admin/NewQuestionDrawer';
import { ScheduleDrawer } from '@/components/assessments/admin/ScheduleDrawer';
import type { CbtBank, CbtDeskData, CbtExam } from '@/types/assessments/cbtDesk';
import { questionKindLabels } from '@/types/assessments/cbtDesk';

function stateTone(state: string) {
    return state === 'closed' ? 'emerald' : state === 'open' ? 'amber' : 'sky';
}

function releaseTone(release: string) {
    return release === 'Released' ? 'emerald' : 'amber';
}

function sentenceCase(value: string) {
    return value.charAt(0).toUpperCase() + value.slice(1);
}

export default function AdminCbt({ banks, exams, log, counts, defaults, routes }: CbtDeskData) {
    const [tab, setTab] = useState(0);
    const [bank, setBank] = useState<CbtBank | null>(null);
    const [exam, setExam] = useState<CbtExam | null>(null);
    const [newQuestion, setNewQuestion] = useState(false);
    const [scheduling, setScheduling] = useState(false);

    function exportExaminations() {
        exportSheet(
            'examination-report',
            ['Examination', 'Date', 'Candidates', 'Release'],
            exams.map((row) => [row.title, row.date, row.candidates, row.release]),
        );
    }

    return (
        <main className="assessment-view space-y-5">
            <PageHeader
                eyebrow="Examination"
                title="CBT examinations"
                description="Build banks, schedule sittings, run them under controlled access, and hold each score until the marker releases it."
                actions={
                    <>
                        <Action icon="chart" onClick={exportExaminations}>
                            Examination report
                        </Action>
                        <Action variant="primary" icon="plus" onClick={() => setScheduling(true)}>
                            Schedule examination
                        </Action>
                    </>
                }
            />
            <Sections
                counts={[counts.banks, counts.exams]}
                labels={['Question banks', 'Examinations', 'Security and invigilation']}
                active={tab}
                change={setTab}
            />
            {tab === 0 && (
                <Card
                    title="Question banks"
                    subtitle="Objective, short answer, essay, programming and practical items kept per course and topic"
                    actions={
                        <>
                            <Badge tone="emerald">
                                {banks.reduce((sum, row) => sum + row.questions, 0)} questions
                            </Badge>
                            <Action
                                size="sm"
                                icon="plus"
                                variant="primary"
                                onClick={() => setNewQuestion(true)}
                            >
                                New question
                            </Action>
                        </>
                    }
                    bodyClassName="p-0"
                >
                    <Table
                        columns={['Bank', 'Items', 'Types', 'Access', '']}
                        rowKeys={banks.map((row) => row.id)}
                        rows={banks.map((row) => [
                            <RecordName key="bank" name={row.topic} meta={`${row.courseTitle} · ${row.course}`} />,
                            <span key="items" className="tnum text-[13px]">
                                {row.questions}
                            </span>,
                            <span key="types" className="text-[13px] text-ink-500">
                                {row.types
                                    .split(', ')
                                    .map((kind) => questionKindLabels[kind] ?? kind)
                                    .join(', ') || 'No questions yet'}
                            </span>,
                            <Badge key="access" tone={row.access === 'restricted' ? 'amber' : 'slate'}>
                                {row.access === 'restricted' ? 'Restricted to officers' : 'Open to lecturer'}
                            </Badge>,
                            <div key="actions" className="flex justify-end">
                                <Action size="sm" onClick={() => setBank(row)}>
                                    Open bank
                                </Action>
                            </div>,
                        ])}
                    />
                </Card>
            )}
            {tab === 1 && (
                <Card
                    title="Examinations"
                    subtitle="Access window, duration, attempts recorded, accommodations and release status"
                    actions={
                        <Badge tone="sky">
                            {exams.filter((row) => row.state === 'scheduled').length} scheduled
                        </Badge>
                    }
                    bodyClassName="p-0"
                >
                    <Table
                        columns={['Examination', 'Date', 'Duration', 'Attempts', 'State', 'Result release', '']}
                        rowKeys={exams.map((row) => row.id)}
                        rows={exams.map((row) => [
                            <RecordName key="exam" name={row.title} meta={row.course} />,
                            <span key="date" className="text-[13px] text-ink-600">
                                {row.date}
                            </span>,
                            <span key="duration" className="tnum text-[13px]">
                                {row.duration}
                            </span>,
                            <span key="attempts" className="tnum text-[13px]">
                                {row.attempts} / {row.candidates}
                            </span>,
                            <Badge key="state" tone={stateTone(row.state)}>
                                {sentenceCase(row.state)}
                            </Badge>,
                            <Badge key="release" tone={releaseTone(row.release)}>
                                {row.release}
                            </Badge>,
                            <div key="actions" className="flex justify-end">
                                <Action size="sm" onClick={() => setExam(row)}>
                                    Blueprint
                                </Action>
                            </div>,
                        ])}
                    />
                </Card>
            )}
            {tab === 2 && <CbtSecurityPanel log={log} exams={exams} />}
            <Note>
                Each attempt keeps the paper that was actually drawn, so a result can be reproduced against the
                candidate record at any time.
            </Note>
            {newQuestion && <NewQuestionDrawer routes={routes} close={() => setNewQuestion(false)} />}
            {bank && (
                <BankDrawer
                    key={bank.id}
                    bank={bank}
                    routes={routes}
                    close={() => setBank(null)}
                />
            )}
            {scheduling && (
                <ScheduleDrawer routes={routes} defaults={defaults} close={() => setScheduling(false)} />
            )}
            {exam && <ExaminationDrawer key={exam.id} exam={exam} close={() => setExam(null)} />}
        </main>
    );
}