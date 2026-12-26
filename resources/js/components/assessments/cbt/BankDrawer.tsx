import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { Note } from '@/components/ui/feedback/Note';
import { Drawer } from '../Drawer';
import { PromptText } from '../questions/PromptText';
import { BankEditor } from './BankEditor';
import { useCbtRecord } from './useCbtRecord';
import type { CbtDeskData } from '@/types/assessments/cbtDesk';
import type { CbtBank, CbtBankDetail, CbtEditableQuestion } from '@/types/assessments/cbtBank';
import { editableQuestion, questionKindLabels } from '@/types/assessments/cbtBank';

type Props = {
    bank: CbtBank;
    routes: CbtDeskData['routes'];
    canAuthor: boolean;
    close: () => void;
};

function scheduledCopy(sittings: number) {
    const plural = sittings === 1 ? 'examination' : 'examinations';

    return `This bank answers for ${sittings} scheduled ${plural}, so its questions are fixed: nothing can `
        + 'be added, revised or removed. Author the change in a new bank and schedule that instead.';
}

export function BankDrawer({ bank, routes, canAuthor, close }: Props) {
    const { data, failed } = useCbtRecord<CbtBankDetail>(bank.detail);
    const [editor, setEditor] = useState<'new' | CbtEditableQuestion | null>(null);
    const sittings = bank.sittings;

    if (editor !== null) {
        return (
            <BankEditor
                bank={bank}
                routes={routes}
                question={editor === 'new' ? null : editor}
                close={close}
                back={() => setEditor(null)}
            />
        );
    }

    if (bank.detail === null) {
        return (
            <Drawer title={bank.topic} subtitle={`${bank.courseTitle} · ${bank.questions} questions`} close={close}>
                <Note amber>
                    This bank is restricted to examination officers, so its question text is not shown to you.
                    Ask an officer holding the examinations permission to open it.
                </Note>
                <div className="flex justify-end">
                    <Action onClick={close}>Close</Action>
                </div>
            </Drawer>
        );
    }

    return (
        <Drawer
            title={bank.topic}
            subtitle={`${bank.courseTitle} · ${bank.questions} questions`}
            close={close}
        >
            <Card title="Questions in this bank" bodyClassName="p-0">
                {failed ? (
                    <p role="alert" className="p-4 text-sm text-red-700">
                        This bank could not be loaded.
                    </p>
                ) : data === null ? (
                    <p role="status" className="p-4 text-sm text-ink-500">
                        Loading questions…
                    </p>
                ) : (
                    <Table
                        columns={['Type', 'Question', 'Revision', '']}
                        rowKeys={data.questions.map((question) => question.id)}
                        rows={data.questions.map((question) => [
                            questionKindLabels[question.kind] ?? question.kind,
                            <span key="prompt" className="line-clamp-2 text-[13px] text-ink-700">
                                <PromptText text={question.prompt} />
                            </span>,
                            <span key="revision" className="tnum text-[13px]">
                                {question.revision}
                            </span>,
                            <div key="edit" className="flex justify-end">
                                {editableQuestion(question) && (
                                    <Action size="sm" onClick={() => setEditor(question)}>
                                        Revise
                                    </Action>
                                )}
                            </div>,
                        ])}
                    />
                )}
            </Card>
            {sittings > 0
                ? <Note tone="rose">{scheduledCopy(sittings)}</Note>
                : (
                    <Note amber>
                        Question text is only visible to roles the bank permits. A restricted bank keeps its
                        row on this desk and withholds its questions.
                    </Note>
                )}
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                {canAuthor && sittings === 0 && (
                    <Action variant="primary" disabled={data === null} onClick={() => setEditor('new')}>
                        Add question
                    </Action>
                )}
            </div>
        </Drawer>
    );
}
