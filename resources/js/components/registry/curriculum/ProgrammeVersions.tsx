import { Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import type { ProgrammeVersion } from '@/types/registry/curriculum';

export function ProgrammeVersions({
    versions,
    mapOutcomes,
}: {
    versions: ProgrammeVersion[];
    mapOutcomes: (programme: ProgrammeVersion) => void;
}) {
    return (
        <Records
            tableClass="[&_th:last-child]:w-[150px] [&_td:last-child]:text-right"
            title="Curriculum versions"
            subtitle="Approved versions are retained; changes create a new version rather than overwriting"
            columns={['Code', 'Programme', 'Level', 'Units', 'Version', 'Approved', '']}
            rows={versions.map((p) => {
                const revision = p.revisions[p.revisions.length - 1];
                return [
                    <code key="code" className="text-xs font-medium text-ink-700">
                        {p.code}
                    </code>,
                    <span key="title" className="font-medium text-ink-800">
                        {p.title}
                    </span>,
                    status(`L${p.level}`),
                    <span key="units" className="text-[13px] tnum">
                        {p.units}
                    </span>,
                    status(
                        `v${revision.number} ${revision.state}`,
                        revision.state === 'approved' ? 'emerald' : 'amber',
                    ),
                    <span key="approved" className="text-[13px] text-ink-500">
                        {revision.approved ?? '—'}
                    </span>,
                    <Action key="outcomes" size="sm" onClick={() => mapOutcomes(p)}>
                        Map outcomes
                    </Action>,
                ];
            })}
        />
    );
}
