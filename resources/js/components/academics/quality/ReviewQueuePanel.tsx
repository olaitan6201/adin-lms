import { Link } from '@inertiajs/react';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { DeskQueueItem } from './deskTypes';

const columns = ['Subject', 'Submitted by', 'Submitted', 'Area', 'State'];

function queueLabel(state: string): string {
    if (state === 'in review') {
        return 'In review';
    }

    return 'Awaiting review';
}

function queueTone(state: string): string {
    if (state === 'in review') {
        return 'sky';
    }

    return 'amber';
}

export function ReviewQueuePanel({ items, reviewHref }: { items: DeskQueueItem[]; reviewHref: string | null }) {
    return (
        <RegistryPanel
            subtitle="Curriculum structures, outline revisions and placement corrections awaiting a decision"
            title="Review queue"
            actions={reviewHref === null ? (
                <span className="flex flex-wrap items-center justify-end gap-2">
                    <Action
                        disabled
                        icon="target"
                        size="sm"
                        variant="primary"
                    >
                        Open review
                    </Action>
                    <span className="text-[12px] leading-relaxed text-ink-400">
                        This account cannot open the academic core desk.
                    </span>
                </span>
            ) : (
                <Action
                    href={reviewHref}
                    icon="target"
                    size="sm"
                    variant="primary"
                >
                    Open review
                </Action>
            )}
        >
            {items.length === 0 && (
                <EmptyState
                    description="Reviewed course structures, reviewed outline revisions and unaccepted placement corrections appear here."
                    icon="inbox"
                    title="Nothing is waiting for a review decision."
                />
            )}
            {items.length > 0 && (
                <RegistryTable
                    columns={columns}
                    title="Submissions awaiting a review decision"
                >
                    {items.map((item) => (
                        <tr key={`${item.area}-${item.subject}`}>
                            <td>
                                {item.href === null ? (
                                    <div>
                                        <span className="text-[13px] font-medium text-ink-800">{item.subject}</span>
                                        <p className="text-[12px] text-ink-500">Information only for this account</p>
                                    </div>
                                ) : (
                                    <Link className="text-[13px] font-medium text-ink-800 underline" href={item.href}>
                                        {item.subject}
                                    </Link>
                                )}
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-600">{item.submittedBy}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-500">{item.submitted}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-600">{item.area}</span>
                            </td>
                            <td>
                                <Badge tone={queueTone(item.state)}>{queueLabel(item.state)}</Badge>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}
