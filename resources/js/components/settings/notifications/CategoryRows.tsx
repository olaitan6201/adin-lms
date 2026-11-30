import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Card } from '@/components/ui/layout/Card';
import { ChannelToggle } from './ChannelToggle';
import {
    cadenceOptions,
    type Cadence,
    type CategoryPreference,
    type PreferenceDraft,
} from '@/types/settings/notifications';

type Category = PreferenceDraft['categories'][string];

type Props = {
    categories: CategoryPreference[];
    draft: PreferenceDraft['categories'];
    saved: boolean;
    dirty: boolean;
    processing: boolean;
    errors: Record<string, string>;
    changeChannel: (category: string, channel: string, enabled: boolean) => void;
    changeCadence: (category: string, cadence: Cadence) => void;
    save: () => void;
};

function CategoryRow({
    category,
    state,
    changeChannel,
    changeCadence,
}: {
    category: CategoryPreference;
    state: Category;
    changeChannel: Props['changeChannel'];
    changeCadence: Props['changeCadence'];
}) {
    return (
        <div className="py-4">
            <div className="flex flex-wrap items-start justify-between gap-3">
                <div className="min-w-0">
                    <p className="text-[13.5px] font-medium text-ink-800">{category.label}</p>
                    <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">{category.description}</p>
                </div>
                <label className="shrink-0">
                    <span className="sr-only">Digest for {category.label}</span>
                    <select
                        className="rounded-full bg-ink-100 px-2.5 py-1 text-[11px] font-medium text-ink-600 focus-visible:ring-2 focus-visible:ring-brand-500"
                        value={state.cadence}
                        onChange={(event) => changeCadence(category.id, event.target.value as Cadence)}
                    >
                        {cadenceOptions.map((option) => (
                            <option key={option} value={option}>
                                {option.charAt(0).toUpperCase()}
                                {option.slice(1)}
                                {' digest'}
                            </option>
                        ))}
                    </select>
                </label>
            </div>
            <div className="mt-3 grid grid-cols-1 gap-2 sm:grid-cols-3">
                {category.channels.map((channel) => (
                    <ChannelToggle
                        key={channel.id}
                        category={category.id}
                        channel={channel}
                        checked={state.channels[channel.id]}
                        change={changeChannel}
                    />
                ))}
            </div>
            {!category.produced && (
                <p className="mt-2 text-[12px] leading-relaxed text-ink-500">
                    No notice is issued in this family yet. Your selection is saved and applies as soon as one is.
                </p>
            )}
        </div>
    );
}

export function CategoryRows({
    categories,
    draft,
    saved,
    dirty,
    processing,
    errors,
    changeChannel,
    changeCadence,
    save,
}: Props) {
    const state = saved && !dirty ? 'Preferences saved' : 'Changes are local until saved';

    return (
        <Card
            title="What you are notified about"
            subtitle="Each category can reach you by a different channel"
            actions={
                <>
                    <Badge tone={saved && !dirty ? 'emerald' : 'slate'}>{state}</Badge>
                    <Action
                        variant="primary"
                        size="sm"
                        icon="save"
                        onClick={save}
                        disabled={processing}
                    >
                        Save preferences
                    </Action>
                </>
            }
            bodyClassName="px-5 py-1"
        >
            <div className="divide-y divide-ink-100">
                {Object.keys(errors).map((key) => (
                    <p key={key} className="py-2 text-[12.5px] text-rose-700">
                        {errors[key]}
                    </p>
                ))}
                {categories.map((category) => (
                    <CategoryRow
                        key={category.id}
                        category={category}
                        state={draft[category.id]}
                        changeChannel={changeChannel}
                        changeCadence={changeCadence}
                    />
                ))}
            </div>
        </Card>
    );
}
