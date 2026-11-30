import { Badge } from '@/components/ui/data-display/Badge';
import type { ChannelChoice } from '@/types/settings/notifications';

type Props = {
    category: string;
    channel: ChannelChoice;
    checked: boolean;
    change: (category: string, channel: string, enabled: boolean) => void;
};

/**
 * One channel cell of the preference grid. A channel this portal has no delivery
 * transport for is never offered as a switch: the saved value is shown, the control
 * is disabled, and the copy states that nothing leaves the portal on it.
 */
export function ChannelToggle({ category, channel, checked, change }: Props) {
    const noticeId = `${category}-${channel.id}-transport`;

    if (!channel.available) {
        return (
            <span className="flex flex-col gap-1.5 rounded-lg border border-dashed border-ink-200 bg-ink-50/60 px-3 py-2">
                <span className="flex items-center gap-2 text-[12.5px] text-ink-600">
                    <input
                        type="checkbox"
                        className="h-4 w-4 rounded border-ink-300 text-brand-600"
                        checked={checked}
                        disabled
                        aria-describedby={noticeId}
                    />
                    <span className="font-medium">{channel.label}</span>
                    <Badge tone="slate">Unavailable</Badge>
                </span>
                <span id={noticeId} className="text-[11.5px] leading-relaxed text-ink-500">
                    {channel.notice}
                </span>
            </span>
        );
    }

    return (
        <label className="flex items-center gap-2 rounded-lg border border-ink-100 px-3 py-2 text-[12.5px] text-ink-700">
            <input
                type="checkbox"
                className="h-4 w-4 rounded border-ink-300 text-brand-600 accent-brand-700"
                checked={checked}
                onChange={(event) => change(category, channel.id, event.target.checked)}
            />
            <span>{channel.label}</span>
        </label>
    );
}
