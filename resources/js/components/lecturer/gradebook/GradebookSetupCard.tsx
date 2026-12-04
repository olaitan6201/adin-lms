import { Icon } from '@/components/icons/Icon';
import { Checkbox } from '@/components/ui/checkbox';
import { Action } from '@/components/ui/controls/Action';
import { Input } from '@/components/ui/input';
import type { SetupDraft, SetupRow } from '@/components/lecturer/gradebook/gradebookSetupDraft';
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
    if (component.key === 'assignment') {
        return `${draft.rows.length} assignment(s) share this ${draft.weight || 0}% component`;
    }

    return 'Marked with a single score';
}

/** One component card: enable it, set its percentage and, for assignments, list the assignments it aggregates. */
export function GradebookSetupCard({ component, draft, change }: Props) {
    const id = `gradebook-setup-${component.key}`;

    function setEnabled(enabled: boolean) {
        change({ ...draft, enabled });
    }

    function setWeight(weight: string) {
        change({ ...draft, weight });
    }

    function changeRow(index: number, patch: Partial<SetupRow>) {
        const rows = draft.rows.map((row, position) => position === index ? { ...row, ...patch } : row);
        change({ ...draft, rows });
    }

    function addRow() {
        const row = { title: `Assignment ${draft.rows.length + 1}`, maximum: draft.weight };
        change({ ...draft, rows: [...draft.rows, row] });
    }

    function removeRow(index: number) {
        change({ ...draft, rows: draft.rows.filter((_, position) => position !== index) });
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
            {component.key === 'assignment' && draft.enabled && (
                <div className="mt-3 space-y-2">
                    {draft.rows.map((row, index) => (
                        <div key={`${component.key}-${index}`} className="flex items-center gap-2">
                            <Input
                                className="input h-9 min-w-0 flex-1 px-2"
                                aria-label={`Assignment ${index + 1} title`}
                                placeholder="Assignment title"
                                value={row.title}
                                onChange={(event) => {
                                    changeRow(index, { title: event.target.value });
                                }}
                            />
                            <Input
                                className="input tnum h-9 w-20 px-2 text-right"
                                type="number"
                                min="1"
                                step="1"
                                inputMode="numeric"
                                aria-label={`Assignment ${index + 1} maximum marks`}
                                value={row.maximum}
                                onChange={(event) => {
                                    changeRow(index, { maximum: event.target.value });
                                }}
                            />
                            <button
                                type="button"
                                className="btn btn-ghost btn-sm px-2"
                                aria-label={`Remove assignment ${index + 1}`}
                                onClick={() => {
                                    removeRow(index);
                                }}
                            >
                                <Icon name="trash" className="h-4 w-4" />
                            </button>
                        </div>
                    ))}
                    <Action icon="plus" size="sm" onClick={addRow}>
                        Add assignment
                    </Action>
                </div>
            )}
            <p className="mt-2 text-[11.5px] text-ink-400">{footnote(component, draft)}</p>
        </div>
    );
}
