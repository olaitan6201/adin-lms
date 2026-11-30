import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { DeskCheck } from './deskTypes';

const columns = ['Course', 'Area', 'Rule', 'Evidence', 'Result'];

export function ChecksPanel({ checks, exportHref }: { checks: DeskCheck[]; exportHref: string | null }) {
    return (
        <RegistryPanel
            subtitle="Each check names the rule and the evidence behind the result"
            title="Checks run"
            actions={exportHref === null ? (
                <span className="flex flex-wrap items-center justify-end gap-2">
                    <Action
                        disabled
                        icon="download"
                        size="sm"
                        variant="outline"
                    >
                        Export report
                    </Action>
                    <span className="text-[12px] leading-relaxed text-ink-400">
                        Nothing is recorded to export yet. Run the checks first.
                    </span>
                </span>
            ) : (
                <a
                    className="btn btn-outline btn-sm"
                    download
                    href={exportHref}
                >
                    <Icon
                        className="h-4 w-4"
                        name="download"
                    />
                    <span>Export report</span>
                </a>
            )}
        >
            {checks.length === 0 && (
                <EmptyState
                    description="Run the checks to record the rule and the evidence behind every result."
                    icon="shield"
                    title="No checks recorded yet."
                />
            )}
            {checks.length > 0 && (
                <RegistryTable
                    columns={columns}
                    title="Compliance checks recorded in the latest run"
                >
                    {checks.map((check) => (
                        <tr key={check.id}>
                            <td>
                                <span className="text-[12.5px] font-medium text-ink-800">{check.course}</span>
                            </td>
                            <td>
                                <span className="text-[13px] text-ink-700">{check.area}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] leading-relaxed text-ink-500">{check.rule}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-600">{check.evidence}</span>
                            </td>
                            <td>
                                <Badge tone={check.tone}>{check.result}</Badge>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}
