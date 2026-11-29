import { status } from '@/components/registry/Records';
import { Icon } from '@/components/icons/Icon';
import { Card } from '@/components/ui/layout/Card';
import type { ContentCheck, ContentCounts } from '@/types/registry/content';

export function ChecklistPanel({ checks, counts }: { checks: ContentCheck[]; counts: ContentCounts }) {
    const totals: [string, string][] = [
        ['Lessons', String(counts.lessons)],
        ['Published', String(counts.published)],
        ['Drafts', String(counts.drafts)],
        ['Resources', String(counts.resources)],
        ['Revisions', String(counts.revisions)],
        ['Withdrawn', String(counts.withdrawn)],
    ];

    return (
        <>
            <Card title="Register totals" subtitle="Counted from the live lesson and resource registers">
                <dl className="grid grid-cols-2 gap-3 sm:grid-cols-3">
                    {totals.map(([label, value]) => (
                        <div key={label} className="rounded-lg bg-ink-50 p-3">
                            <dt className="text-[11px] tracking-wide text-ink-400 uppercase">{label}</dt>
                            <dd className="tnum text-lg font-semibold text-ink-800">{value}</dd>
                        </div>
                    ))}
                </dl>
            </Card>
            <Card title="Authoring completeness" subtitle="Derived from the same rows the tables above render">
                <ul className="divide-y divide-ink-100">
                    {checks.map((check) => (
                        <li key={check.label} className="flex items-center justify-between gap-3 py-2.5">
                            <span className="flex items-center gap-2 text-[13px] text-ink-700">
                                <Icon
                                    name={check.attention ? 'clock' : 'check'}
                                    className={check.attention ? 'size-4 text-amber-500' : 'size-4 text-brand-600'}
                                />
                                {check.label}
                            </span>
                            {status(check.value, check.attention ? 'amber' : 'emerald')}
                        </li>
                    ))}
                </ul>
            </Card>
        </>
    );
}
