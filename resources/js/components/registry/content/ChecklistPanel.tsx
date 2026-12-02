import { status } from '@/components/registry/Records';
import { Icon } from '@/components/icons/Icon';
import { Card } from '@/components/ui/layout/Card';
import type { ContentCheck } from '@/types/registry/content';

export function ChecklistPanel({ checks }: { checks: ContentCheck[] }) {
    return (
        <Card
            title="Authoring completeness"
            subtitle="Structural checks run against the SRS content requirements"
        >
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
    );
}
