import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import type { CbtExamDetail } from '@/types/assessments/cbtDesk';

/**
 * The paper as it was built: each blueprint section with the items and marks it carries, then the slots
 * behind them. A slot drawn from a bank shows its topic; a fixed slot shows the stored revision.
 */
export function BlueprintSections({ blueprint }: { blueprint: CbtExamDetail }) {
    return (
        <Card title="Blueprint" subtitle={`Total ${blueprint.maximum} marks`} bodyClassName="p-0">
            <Table
                columns={['Section', 'Items', 'Marks', 'Types']}
                rowKeys={blueprint.sections.map((section) => section.section)}
                rows={blueprint.sections.map((section) => [
                    <span key="section" className="font-medium text-ink-800">
                        {section.section}
                    </span>,
                    <span key="items" className="tnum text-[13px]">
                        {section.items}
                    </span>,
                    <span key="marks" className="tnum text-[13px]">
                        {section.marks}
                    </span>,
                    <span key="types" className="text-[13px] text-ink-500">
                        {section.types}
                    </span>,
                ])}
            />
            <div className="border-t border-ink-100">
                <Table
                    columns={['Slot', 'Question', 'Points']}
                    rowKeys={blueprint.slots.map((slot) => slot.id)}
                    rows={blueprint.slots.map((slot) => [
                        slot.kind,
                        <span key="question" className="line-clamp-2 text-[13px] text-ink-700">
                            {slot.question}
                        </span>,
                        <span key="points" className="tnum text-[13px]">
                            {slot.points}
                        </span>,
                    ])}
                />
            </div>
        </Card>
    );
}
