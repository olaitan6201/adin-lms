import { useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { Bank, Question } from '@/types/assessments/cbt';
import { Drawer } from '../Drawer';
import { Note } from '@/components/ui/feedback/Note';
import { type Values, Editor } from '../Editor';

const types = ['MCQ', 'True/False', 'Matching', 'Gap-fill', 'Short answer', 'Essay', 'Programming'];

function typeTone(type: string) {
    if (type === 'MCQ') {
        return 'sky';
    }

    return type === 'Essay' ? 'amber' : 'slate';
}

function levelTone(level: string) {
    if (level === 'Easy') {
        return 'emerald';
    }

    return level === 'Hard' ? 'rose' : 'amber';
}

export function BankPanel({
    bank,
    items,
    add,
    close,
}: {
    bank: Bank;
    items: Question[];
    add: (q: Question) => void;
    close: () => void;
}) {
    const [adding, setAdding] = useState(false);
    function saveQuestion(values: Values) {
        add({
            id: crypto.randomUUID(),
            no: items.length + 1,
            stem: values.Stem,
            type: values.Type,
            marks: Number(values.Marks),
            difficulty: values.Level,
            answered: 0,
        });
        setAdding(false);
    }

    return (
        <Drawer
            title={bank.name}
            subtitle={`${bank.questions} questions · ${bank.security === 'restricted' ? 'restricted to examination officers' : 'open to lecturer'}`}
            close={close}
        >
            <Card title="Questions in this bank" bodyClassName="p-0">
                <Table
                    columns={['#', 'Type', 'Stem', 'Marks', 'Level']}
                    rowKeys={items.map((question) => question.id)}
                    rows={items.map((question) => [
                        <span key="no" className="font-mono text-[12px] text-ink-500">
                            {question.no}
                        </span>,
                        <Badge key="type" tone={typeTone(question.type)}>
                            {question.type}
                        </Badge>,
                        question.stem,
                        <span key="marks" className="tnum text-[13px]">
                            {question.marks}
                        </span>,
                        <Badge key="level" tone={levelTone(question.difficulty)}>
                            {question.difficulty}
                        </Badge>,
                    ])}
                />
            </Card>
            {adding && (
                <Editor
                    fields={[
                        { label: 'Stem', type: 'textarea', required: true },
                        { label: 'Type', options: types },
                        { label: 'Marks', type: 'number', min: 1, initial: '2', required: true },
                        { label: 'Level', options: ['Easy', 'Medium', 'Hard'] },
                    ]}
                    label="Save question"
                    save={saveQuestion}
                />
            )}
            <Note amber>
                This sample keeps question edits on this page. Opening a bank does not create an audit entry.
            </Note>
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                <Action variant="primary" onClick={() => setAdding(!adding)}>
                    {adding ? 'Cancel' : 'Add question'}
                </Action>
            </div>
        </Drawer>
    );
}
