import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Section } from '@/components/registry/Section';
import { Drawer } from '../Drawer';
import { Details } from '../RecordDetails';
import { useCbtRecord } from './useCbtRecord';
import type { CbtExam, CbtExamDetail } from '@/types/assessments/cbtDesk';

export function ExaminationDrawer({ exam, close }: { exam: CbtExam; close: () => void }) {
    const { data, failed } = useCbtRecord<CbtExamDetail>(exam.detail);

    return (
        <Drawer
            title={exam.title}
            subtitle={`${exam.date} · ${exam.duration} · ${exam.candidates} candidates`}
            close={close}
        >
            {failed ? (
                <p role="alert">This examination could not be loaded.</p>
            ) : data === null ? (
                <p role="status">Loading blueprint…</p>
            ) : (
                <>
                    <Section title="Access and release" defaultOpen>
                        <Details
                            items={[
                                ['Window', `${data.opensAt} – ${data.closesAt}`],
                                ['Duration', data.duration],
                                ['Attempt limit', String(data.maxAttempts)],
                                ['Shuffle options', data.shuffle ? 'Yes' : 'No'],
                                ['Result release', data.release],
                                ['Observe visibility', data.policy['Observe visibility'] ? 'On' : 'Off'],
                                ['Block copy', data.policy['Block copy'] ? 'On' : 'Off'],
                                ['Accommodations', String(data.accommodations)],
                            ]}
                        />
                    </Section>
                    <Section
                        title="Blueprint"
                        summary={`${data.slots.length} slots · ${data.maximum} marks`}
                    >
                        <Table
                            columns={['Slot', 'Question', 'Points']}
                            rowKeys={data.slots.map((slot) => slot.id)}
                            rows={data.slots.map((slot) => [
                                slot.kind,
                                <span key="question" className="line-clamp-2 text-[13px] text-ink-700">
                                    {slot.question}
                                </span>,
                                <span key="points" className="tnum text-[13px]">
                                    {slot.points}
                                </span>,
                            ])}
                        />
                    </Section>
                    <Section
                        title="Attempt papers"
                        summary={data.attempts.length === 0 ? 'No attempts yet' : `${data.attempts.length} papers`}
                    >
                        {data.attempts.length === 0 ? (
                            <p className="text-sm text-ink-500">No candidate has started this sitting.</p>
                        ) : (
                            <Table
                                columns={['Candidate', 'Paper', 'Started', 'State']}
                                rowKeys={data.attempts.map((attempt) => attempt.id)}
                                rows={data.attempts.map((attempt) => [
                                    <span key="candidate" className="min-w-0">
                                        <span className="block font-medium text-ink-800">{attempt.student}</span>
                                        <span className="block font-mono text-[11px] text-ink-400">
                                            {attempt.matric}
                                        </span>
                                    </span>,
                                    `Attempt ${attempt.ordinal}`,
                                    attempt.started,
                                    <Badge key="state" tone={attempt.state === 'submitted' ? 'emerald' : 'slate'}>
                                        {attempt.state.replace('_', ' ')}
                                    </Badge>,
                                ])}
                            />
                        )}
                    </Section>
                </>
            )}
            <div className="flex justify-end">
                <Action onClick={close}>Close</Action>
            </div>
        </Drawer>
    );
}