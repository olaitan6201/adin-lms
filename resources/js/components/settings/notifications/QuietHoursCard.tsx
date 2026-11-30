import { Icon } from '@/components/icons/Icon';
import { Card } from '@/components/ui/layout/Card';
import { PreferenceSwitch } from './PreferenceSwitch';
import type { QuietHours } from '@/types/settings/notifications';

type Props = {
    quietHours: QuietHours;
    draft: Record<string, boolean>;
    changeSwitch: (key: string, checked: boolean) => void;
};

function windowCopy(quietHours: QuietHours): string {
    if (!quietHours.enabled) {
        return 'No quiet window is saved on this account yet. Digest notices are released one interval after they arrive.';
    }

    return `Non-urgent notifications are held between ${quietHours.from} and ${quietHours.to} and delivered as one digest at ${quietHours.to}.`;
}

export function QuietHoursCard({ quietHours, draft, changeSwitch }: Props) {
    return (
        <Card title="Quiet hours and escalation" subtitle="Urgent items always break through">
            <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                <div className="rounded-xl border border-ink-100 p-4">
                    <p className="text-[13px] font-semibold text-ink-800">Quiet hours</p>
                    <p className="mt-1 text-[12.5px] leading-relaxed text-ink-500">{windowCopy(quietHours)}</p>
                    <div className="mt-3 flex items-center gap-2">
                        <span className="rounded-lg border border-ink-200 px-2.5 py-1 font-mono text-[12px] text-ink-700">
                            {quietHours.from}
                        </span>
                        <span className="text-[12px] text-ink-400">to</span>
                        <span className="rounded-lg border border-ink-200 px-2.5 py-1 font-mono text-[12px] text-ink-700">
                            {quietHours.to}
                        </span>
                    </div>
                </div>
                <div className="rounded-xl border border-ink-100 p-4">
                    <p className="text-[13px] font-semibold text-ink-800">Escalation</p>
                    <p className="mt-1 text-[12.5px] leading-relaxed text-ink-500">
                        Approval notices follow the digest you set above. The portal does not move a waiting approval to
                        another officer on its own.
                    </p>
                    <div className="mt-3 flex items-center gap-2 text-[12px] text-ink-600">
                        <Icon name="target" className="h-4 w-4 text-brand-600" />
                        <span>Set the approvals digest to control when escalations reach you</span>
                    </div>
                </div>
            </div>
            <div className="divide-y divide-ink-100">
                {quietHours.switches.map((row) => (
                    <PreferenceSwitch
                        key={row.key}
                        name={row.key}
                        label={row.label}
                        description={row.description}
                        checked={draft[row.key]}
                        change={(checked) => changeSwitch(row.key, checked)}
                    />
                ))}
            </div>
        </Card>
    );
}
