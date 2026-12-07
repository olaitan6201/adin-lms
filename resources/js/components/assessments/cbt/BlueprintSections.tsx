import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { kindLabel, kindsLabel } from '@/components/assessments/exams/questionFaces';
import type { CbtExamDetail } from '@/types/assessments/cbtDesk';

/**
 * The paper as the lecturer built it: each bank that contributed questions, the items and marks it carries
 * and the kinds it holds, then every question on the paper with the mark it was given.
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
                        {kindsLabel(section.types)}
                    </span>,
                ])}
            />
            <div className="border-t border-ink-100">
                <Table
                    columns={['Kind', 'Question', 'Points']}
                    rowKeys={blueprint.slots.map((slot) => slot.id)}
                    rows={blueprint.slots.map((slot) => [
                        kindLabel(slot.kind),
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
