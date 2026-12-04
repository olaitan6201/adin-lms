import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { Icon } from '@/components/icons/Icon';
import type { DeskSubmission } from '@/types/assessments/assignments';

export function SubmittedWorkCard({ row }: { row: DeskSubmission }) {
    return (
        <Card title="Submitted work">
            {row.file && (
                <div className="flex items-center gap-3 rounded-xl border border-ink-100 p-3.5">
                    <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-rose-50 text-rose-700">
                        <Icon name="document" className="h-4 w-4" />
                    </span>
                    <div className="min-w-0 flex-1">
                        <p className="truncate text-[13px] font-medium text-ink-800">{row.file}</p>
                        <p className="mt-0.5 text-xs text-ink-500">
                            {row.size} · uploaded {row.submitted}
                        </p>
                    </div>
                    {row.download && (
                        <Action size="sm" href={row.download}>
                            View
                        </Action>
                    )}
                </div>
            )}
            {row.body && (
                <div
                    className={`rounded-xl border border-ink-100 p-3.5 text-[13px] leading-relaxed break-words whitespace-pre-wrap text-ink-700 ${row.file ? 'mt-3' : ''}`}
                >
                    {row.body}
                </div>
            )}
            {!row.file && !row.body && (
                <p className="text-[13px] text-ink-500">No script attached</p>
            )}
        </Card>
    );
}
