import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Table } from '@/components/ui/data-display/Table';
import { exportSheet } from '@/lib/csv';
import type { CbtExam, CbtLogEntry } from '@/types/assessments/cbtDesk';

function dotTone(level: string) {
    if (level === 'warn') {
        return 'bg-amber-500';
    }

    return level === 'ok' ? 'bg-brand-500' : 'bg-ink-300';
}

export function CbtSecurityPanel({ log, exams }: { log: CbtLogEntry[]; exams: CbtExam[] }) {
    return (
        <div className="grid gap-5 xl:grid-cols-2">
            <Card
                title="Integrity and invigilation log"
                subtitle="Recorded when a sitting is configured, a candidate leaves the paper, or an officer reviews a signal"
                actions={
                    <Action
                        size="sm"
                        variant="ghost"
                        onClick={() =>
                            exportSheet(
                                'integrity-log',
                                ['Time', 'Event', 'Examination', 'Actor', 'Level'],
                                log.map((row) => [row.time, row.event, row.exam ?? '', row.actor, row.level]),
                            )
                        }
                    >
                        Export log
                    </Action>
                }
            >
                {log.length === 0 ? (
                    <p className="text-[13px] text-ink-500">No integrity events have been recorded.</p>
                ) : (
                    <ol className="divide-y divide-ink-100">
                        {log.map((row, index) => (
                            <li key={`${row.time}-${index}`} className="flex items-start gap-3 py-2.5">
                                <span className={`mt-0.5 size-2 shrink-0 rounded-full ${dotTone(row.level)}`} />
                                <span className="min-w-0 flex-1">
                                    <span className="block text-[13px] text-ink-700">{row.event}</span>
                                    <span className="mt-0.5 block text-[11px] text-ink-400">
                                        {row.time} · {row.actor}
                                        {row.exam ? ` · ${row.exam}` : ''}
                                    </span>
                                </span>
                            </li>
                        ))}
                    </ol>
                )}
            </Card>
            <Card
                title="Accommodations and release"
                subtitle="Approved arrangements per sitting and whether its results have been released"
                bodyClassName="p-0"
            >
                <Table
                    columns={['Examination', 'Accommodations', 'Attempts', 'Release']}
                    rowKeys={exams.map((exam) => exam.id)}
                    rows={exams.map((exam) => [
                        <span key="exam" className="min-w-0">
                            <span className="block font-medium text-ink-800">{exam.title}</span>
                            <span className="block font-mono text-[11px] text-ink-400">{exam.course}</span>
                        </span>,
                        <span key="accommodations" className="tnum text-[13px]">
                            {exam.accommodations}
                        </span>,
                        <span key="attempts" className="tnum text-[13px]">
                            {exam.attempts} / {exam.candidates}
                        </span>,
                        exam.release,
                    ])}
                />
            </Card>
        </div>
    );
}