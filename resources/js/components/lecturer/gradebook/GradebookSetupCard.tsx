import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import {
    componentFootnote,
    componentHint,
} from '@/components/lecturer/gradebook/gradebookComponents';
import { GradebookComponentMembers } from '@/components/lecturer/gradebook/GradebookComponentMembers';
import type { SetupDraft } from '@/components/lecturer/gradebook/gradebookSetupDraft';
import type { LecturerGradebookComponentPreset } from '@/types/lecturer/gradebook';

type Props = {
    component: LecturerGradebookComponentPreset;
    draft: SetupDraft;
    change: (next: SetupDraft) => void;
};

/** One component card: enable it and set its percentage. What it covers comes from the course's records. */
export function GradebookSetupCard({ component, draft, change }: Props) {
    const id = `gradebook-setup-${component.key}`;

    function setEnabled(enabled: boolean) {
        change({ ...draft, enabled });
    }

    function setWeight(weight: string) {
        change({ ...draft, weight });
    }

    return (
        <div className={`rounded-xl border border-ink-100 p-4 ${draft.enabled ? '' : 'bg-ink-50/40'}`}>
            <div className="flex items-start justify-between gap-3">
                <label className="flex cursor-pointer items-start gap-2.5">
                    <Checkbox
                        id={id}
                        className="mt-0.5"
                        checked={draft.enabled}
                        onCheckedChange={(checked) => {
                            setEnabled(checked === true);
                        }}
                    />
                    <span>
                        <span className="block text-[13.5px] font-semibold text-ink-800">{component.title}</span>
                        <span className="mt-0.5 block text-xs text-ink-500">{componentHint(component.key)}</span>
                    </span>
                </label>
                <span className="flex shrink-0 items-center gap-1.5">
                    <Input
                        className="input tnum h-9 w-20 px-2 text-right"
                        type="number"
                        min="0"
                        max="100"
                        step="0.01"
                        inputMode="decimal"
                        aria-label={`${component.title} percentage`}
                        value={draft.weight}
                        disabled={!draft.enabled}
                        onChange={(event) => {
                            setWeight(event.target.value);
                        }}
                    />
                    <span className="text-[13px] text-ink-500">%</span>
                </span>
            </div>
            <div className="mt-3 flex items-center gap-2">
                <input
                    type="range"
                    min="0"
                    max="100"
                    value={Number.parseFloat(draft.weight) || 0}
                    aria-label={`${component.title} weight`}
                    className="h-1.5 w-full cursor-pointer appearance-none rounded-full bg-ink-100 accent-brand-600"
                    disabled={!draft.enabled}
                    onChange={(event) => {
                        setWeight(event.target.value);
                    }}
                />
            </div>
            <GradebookComponentMembers members={component.members} />
            <p className="mt-2 text-[11.5px] text-ink-400">
                {componentFootnote(component.key, draft.weight || '0', component.members.length)}
            </p>
        </div>
    );
}
