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

    const end = quietHours.to;

    return `Digest notices wait for the next ${end} instead of going out when they arrive, and a weekly digest`
        + ` waits for next Friday at ${end}. Only the end of the window times a release; the window itself is a`
        + ' portal default this desk does not edit.';
}

export function QuietHoursCard({ quietHours, draft, changeSwitch }: Props) {
    return (
        <Card title="Quiet hours and escalation" subtitle="The saved window decides when a digest notice is released">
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
                        No approval notice is issued in this portal yet, so the approvals digest changes nothing today.
                        The portal does not move a waiting approval to another officer on its own.
                    </p>
                    <div className="mt-3 flex items-center gap-2 text-[12px] text-ink-600">
                        <Icon name="target" className="h-4 w-4 text-brand-600" />
                        <span>Approvals digest is chosen in the notice families above</span>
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
