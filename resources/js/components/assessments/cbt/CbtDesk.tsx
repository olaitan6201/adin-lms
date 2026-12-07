import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Note } from '@/components/ui/feedback/Note';
import { Sections } from '@/components/assessments/Sections';
import { exportSheet } from '@/lib/csv';
import { BankDrawer } from './BankDrawer';
import { BankTable } from './BankTable';
import { CbtSecurityPanel } from './CbtSecurityPanel';
import { ExaminationDrawer } from './ExaminationDrawer';
import { ExamTable } from './ExamTable';
import { NewBankDrawer } from './NewBankDrawer';
import { ScheduleDrawer } from './ScheduleDrawer';
import type { CbtBank, CbtDeskProps, CbtExam } from '@/types/assessments/cbtDesk';

export function CbtDesk({
    banks,
    exams,
    log,
    counts,
    capabilities,
    defaults,
    routes,
    title,
    description,
    sections,
}: CbtDeskProps) {
    const [tab, setTab] = useState(0);
    const [bank, setBank] = useState<CbtBank | null>(null);
    const [exam, setExam] = useState<CbtExam | null>(null);
    const [banking, setBanking] = useState(false);
    const [scheduling, setScheduling] = useState(false);
    const author = capabilities.author;

    function report() {
        exportSheet(
            'examination-report',
            ['Examination', 'Date', 'Candidates', 'Release'],
            exams.map((row) => [row.title, row.date, row.candidates, row.release]),
        );
    }

    function openBank(row: CbtBank) {
        setBank(row);
    }

    function closeBank() {
        setBank(null);
    }

    function openExam(row: CbtExam) {
        setExam(row);
    }

    function closeExam() {
        setExam(null);
    }

    return (
        <>
            <PageHeader
                eyebrow="Examination"
                title={title}
                description={description}
                actions={
                    <>
                        <Action icon="chart" onClick={report}>
                            Examination report
                        </Action>
                        {author && (
                            <Action
                                variant="primary"
                                icon="plus"
                                onClick={() => setScheduling(true)}
                            >
                                Schedule examination
                            </Action>
                        )}
                    </>
                }
            />
            <Sections
                labels={sections}
                counts={[counts.banks, counts.exams]}
                active={tab}
                change={setTab}
            />
            {tab === 0 && (
                <BankTable
                    rows={banks}
                    author={author}
                    open={openBank}
                    create={() => setBanking(true)}
                />
            )}
            {tab === 1 && <ExamTable rows={exams} open={openExam} />}
            {tab === 2 && <CbtSecurityPanel log={log} exams={exams} />}
            <Note>
                Each attempt keeps the paper that was actually drawn, so a result can be reproduced against the
                candidate record at any time.
            </Note>
            {banking && (
                <NewBankDrawer
                    routes={routes}
                    close={() => setBanking(false)}
                />
            )}
            {bank && (
                <BankDrawer
                    key={bank.id}
                    bank={bank}
                    routes={routes}
                    canAuthor={author}
                    close={closeBank}
                />
            )}
            {scheduling && (
                <ScheduleDrawer
                    routes={routes}
                    defaults={defaults}
                    banks={banks}
                    exams={exams}
                    close={() => setScheduling(false)}
                />
            )}
            {exam && (
                <ExaminationDrawer
                    key={exam.id}
                    exam={exam}
                    close={closeExam}
                />
            )}
        </>
    );
}
