import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { Exam, SittingDraft, BlueprintData } from '@/types/assessments/cbt';
import { Drawer } from './Drawer';
import { SittingConfiguration } from './cbt/SittingConfiguration';

export function Blueprint({
    exam,
    close,
    save,
    data,
}: {
    data: BlueprintData;
    exam?: Exam;
    close: () => void;
    save: (draft: SittingDraft) => void;
}) {
    const papers = data.papersByExam[exam?.id ?? ''] ?? [];
    const accommodations = data.accommodations[exam?.id ?? ''] ?? 0;

    return (
        <Drawer
            title={exam ? `${exam.title.replace(/ examination$/, '')} blueprint` : 'Schedule examination'}
            subtitle={
                exam &&
                `${exam.date} · ${exam.duration.replace(' min', ' minutes')} · ${exam.candidates} candidates`
            }
            close={close}
        >
            <Card
                title="Blueprint"
                subtitle={`Total ${data.examBlueprint.reduce((sum, s) => sum + s.marks, 0)} marks`}
                bodyClassName="p-0"
            >
                <Table
                    columns={['Section', 'Items', 'Marks', 'Types']}
                    rowKeys={data.examBlueprint.map((section) => section.section)}
                    rows={data.examBlueprint.map((section) => [
                        <span key="section" className="font-medium text-ink-800">
                            {section.section}
                        </span>,
                        <span key="items" className="tnum text-[13px]">
                            {section.items}
                        </span>,
                        <span key="marks" className="tnum text-[13px]">
                            {section.marks}
                        </span>,
                        <span key="type" className="text-[13px] text-ink-500">
                            {section.type}
                        </span>,
                    ])}
                />
            </Card>
            <SittingConfiguration exam={exam} data={data} save={save} />
            <Card
                title="Attempt papers"
                subtitle="The paper drawn for each attempt, kept as issued so a candidate can be shown exactly what they sat"
            >
                <div className="rounded-xl border border-ink-100 p-3.5">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-[13px] font-medium text-ink-800">
                            Attempt 1 · drawn per candidate
                        </span>
                        <Badge tone="sky">Seeded draw</Badge>
                    </div>
                    <p className="mt-1 text-[12px] leading-relaxed text-ink-500">
                        Each candidate receives a different question order and option order from the same
                        blueprint. The drawn paper is preserved with the attempt and cannot be regenerated
                        afterwards.
                    </p>
                    <div className="mt-3">
                        <Table
                            columns={['Candidate', 'Paper', 'Started', 'State']}
                            rows={papers.map((paper) => [
                                <span key="candidate" className="font-mono text-[12px] text-ink-600">
                                    {paper[0]}
                                </span>,
                                <span key="paper" className="font-mono text-[12px] text-ink-800">
                                    {paper[1]}
                                </span>,
                                <span key="started" className="text-[12.5px] text-ink-600">
                                    {paper[2]}
                                </span>,
                                <Badge key="state" tone={paper[3] === 'Submitted' ? 'emerald' : 'slate'}>
                                    {paper[3]}
                                </Badge>,
                            ])}
                        />
                    </div>
                </div>
                <div className="mt-3 rounded-xl border border-ink-100 p-3.5">
                    <div className="flex items-center justify-between gap-3">
                        <span className="text-[13px] font-medium text-ink-800">Re-issue rule</span>
                        <Badge tone="amber">Second attempt</Badge>
                    </div>
                    <p className="mt-1 text-[12px] leading-relaxed text-ink-500">
                        A candidate who is re-scheduled sits a new attempt drawn from the same blueprint.
                        The first paper is retained and shown to the reviewer alongside the second.
                    </p>
                </div>
            </Card>
            <Card title="Accommodations">
                <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                    <div>
                        <p className="text-[13px] font-medium text-ink-800">
                            {accommodations} candidates approved
                        </p>
                        <p className="mt-0.5 text-xs text-ink-500">
                            Additional time or separate invigilation, recorded against the candidate
                        </p>
                    </div>
                    <Badge tone="sky">{accommodations}</Badge>
                </div>
            </Card>
            <div className="flex justify-end gap-2">
                <Action onClick={close}>Close</Action>
                <button className="btn btn-primary" form="sitting-configuration">
                    Save
                </button>
            </div>
        </Drawer>
    );
}