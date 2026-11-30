import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { FindingDecision } from './FindingDecision';
import type { DeskFinding } from './deskTypes';

const columns = ['Finding', 'Course', 'Owner', 'Age', 'State', ''];

export function FindingsPanel({ findings }: { findings: DeskFinding[] }) {
    return (
        <RegistryPanel
            subtitle="A finding is closed only by the person who raised it"
            title="Findings"
        >
            {findings.length === 0 && (
                <EmptyState
                    description="Every check that fails raises a finding here, and a closed finding stays for the audit trail."
                    icon="check"
                    title="No findings open."
                />
            )}
            {findings.length > 0 && (
                <RegistryTable
                    columns={columns}
                    title="Findings awaiting a reviewer decision"
                >
                    {findings.map((finding) => (
                        <tr key={finding.id}>
                            <td>
                                <span className="flex items-center gap-2">
                                    <span className={`h-2 w-2 shrink-0 rounded-full ${finding.dot}`} />
                                    <span className="text-[13px] font-medium text-ink-800">{finding.title}</span>
                                </span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-600">{finding.course}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-600">{finding.owner}</span>
                            </td>
                            <td>
                                <span className="text-[12.5px] text-ink-500">{finding.age}</span>
                            </td>
                            <td>
                                <Badge tone={finding.tone}>{finding.label}</Badge>
                            </td>
                            <td>
                                <div className="flex justify-end">
                                    <FindingDecision finding={finding} />
                                </div>
                            </td>
                        </tr>
                    ))}
                </RegistryTable>
            )}
        </RegistryPanel>
    );
}
