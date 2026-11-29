import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { Drawer } from '../Drawer';
import { QuestionForm } from '../questions/QuestionForm';
import { useCbtRecord } from './useCbtRecord';
import type { CbtBank, CbtBankDetail, CbtBankQuestion, CbtDeskData } from '@/types/assessments/cbtDesk';
import { questionKindLabels } from '@/types/assessments/cbtDesk';

type Props = {
    bank: CbtBank;
    routes: CbtDeskData['routes'];
    close: () => void;
};

export function BankDrawer({ bank, routes, close }: Props) {
    const { data, failed } = useCbtRecord<CbtBankDetail>(bank.detail);
    const [editor, setEditor] = useState<'new' | CbtBankQuestion | null>(null);

    if (editor === 'new') {
        return (
            <Drawer title="New question" subtitle={`${bank.topic} · ${bank.course}`} close={close}>
                <QuestionForm
                    action={routes.questions}
                    hidden={{ course: data?.courseId ?? '' }}
                    initial={{ topic: bank.topic }}
                    submitLabel="Add question"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
                <Action onClick={() => setEditor(null)}>Back to bank</Action>
            </Drawer>
        );
    }

    if (editor !== null) {
        return (
            <Drawer title="Revise question" subtitle={`Revision ${editor.revision} · ${bank.topic}`} close={close}>
                <QuestionForm
                    action={editor.update}
                    method="put"
                    initial={editor.values}
                    submitLabel="Save revision"
                    cancelHref={routes.page}
                    onSuccess={close}
                />
                <Action onClick={() => setEditor(null)}>Back to bank</Action>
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
                        columns={['Type', 'Prompt', 'Revision', '']}
                        rowKeys={data.questions.map((question) => question.id)}
                        rows={data.questions.map((question) => [
                            questionKindLabels[question.kind] ?? question.kind,
                            <span key="prompt" className="line-clamp-2 text-[13px] text-ink-700">
                                {question.prompt}
                            </span>,
                            <span key="revision" className="tnum text-[13px]">
                                {question.revision}
                            </span>,
                            <div key="edit" className="flex justify-end">
                                <Action size="sm" onClick={() => setEditor(question)}>
                                    Revise
                                </Action>
                            </div>,
                        ])}
                    />
                )}
            </Card>
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                <Action variant="primary" disabled={data === null} onClick={() => setEditor('new')}>
                    Add question
                </Action>
            </div>
        </Drawer>
    );
}