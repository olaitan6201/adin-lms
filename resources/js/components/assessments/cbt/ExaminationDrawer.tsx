import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Note } from '@/components/ui/feedback/Note';
import { Section } from '@/components/registry/Section';
import { Drawer } from '../Drawer';
import { Details } from '../RecordDetails';
import { BlueprintSections } from './BlueprintSections';
import { SittingConfiguration } from './SittingConfiguration';
import { useCbtRecord } from './useCbtRecord';
import type { CbtExam, CbtExamDetail } from '@/types/assessments/cbtDesk';

/**
 * The banks this sitting has a claim on. A sitting must reproduce the paper it drew, so each of these banks
 * is closed to edits for as long as the sitting stands; the desk hides their write controls for the same reason.
 */
function BankLocks({ blueprint }: { blueprint: CbtExamDetail }) {
    const banks = blueprint.sections.map((section) => section.section);

    if (banks.length === 0) {
        return (
            <Note>
                This sitting carries no blueprint rows, so no question bank is fixed by it yet.
            </Note>
        );
    }

    return (
        <Note amber>
            {`Questions in ${banks.join(', ')} can no longer be added to, revised or removed while this sitting stands.`}
        </Note>
    );
}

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
                    <BlueprintSections blueprint={data} />
                    <BankLocks blueprint={data} />
                    <SittingConfiguration blueprint={data} />
                    <Section title="Access and release" defaultOpen>
                        <Details
                            items={[
                                ['Duration', data.duration],
                                ['Observe visibility', data.policy['Observe visibility'] ? 'On' : 'Off'],
                                ['Block copy', data.policy['Block copy'] ? 'On' : 'Off'],
                                ['Accommodations', String(data.accommodations)],
                            ]}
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