import { Checkbox } from '@/components/ui/checkbox';
import { Input } from '@/components/ui/input';
import type { SetupDraft } from '@/components/lecturer/gradebook/gradebookSetupDraft';
import type { LecturerGradebookComponentPreset } from '@/types/lecturer/gradebook';

type Props = {
    component: LecturerGradebookComponentPreset;
    draft: SetupDraft;
    change: (next: SetupDraft) => void;
};

const HINTS: Record<string, string> = {
    assignment: 'Assignments and quizzes, aggregated into one percentage',
    attendance: 'Participation compiled from the class register',
    manual: 'A single manually entered score',
    continuous: 'Practical or continuous assessment',
    exam: 'The final examination script',
};

function footnote(component: LecturerGradebookComponentPreset, draft: SetupDraft): string {
    if (component.key !== 'assignment') {
        return 'Marked with a single score';
    }

    return component.members.length === 0
        ? `Every assignment set on this course shares this ${draft.weight || 0}% automatically`
        : `${component.members.length} assignment(s) on this course share this ${draft.weight || 0}% by their maxima`;
}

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
                        <span className="mt-0.5 block text-xs text-ink-500">
                            {HINTS[component.key] ?? 'Assessed component'}
                        </span>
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
            {component.members.length > 0 && (
                <ul className="mt-3 divide-y divide-ink-100 rounded-lg border border-ink-100">
                    {component.members.map((member) => (
                        <li
                            key={member.title}
                            className="flex items-center justify-between gap-3 px-3 py-2"
                        >
                            <span className="min-w-0 truncate text-[13px] text-ink-700">{member.title}</span>
                            <span className="shrink-0 text-[12px] text-ink-500 tnum">{member.maximum} marks</span>
                        </li>
                    ))}
                </ul>
            )}
            <p className="mt-2 text-[11.5px] text-ink-400">{footnote(component, draft)}</p>
        </div>
    );
}
