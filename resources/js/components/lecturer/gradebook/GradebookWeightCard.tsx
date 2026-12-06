import { Checkbox } from '@/components/ui/checkbox';
import {
    componentFootnote,
    componentHint,
} from '@/components/lecturer/gradebook/gradebookComponents';
import { GradebookComponentMembers } from '@/components/lecturer/gradebook/GradebookComponentMembers';
import type { LecturerGradebookComponent } from '@/types/lecturer/gradebook';

/** One component the course is marked under, read back from the approved policy: nothing here is editable. */
export function GradebookWeightCard({ component }: { component: LecturerGradebookComponent }) {
    return (
        <div className={`rounded-xl border border-ink-100 p-4 ${component.enabled ? '' : 'bg-ink-50/40'}`}>
            <div className="flex items-start justify-between gap-3">
                <span className="flex items-start gap-2.5">
                    <Checkbox
                        className="mt-0.5"
                        checked={component.enabled}
                        disabled
                        aria-label={`${component.title} assessed on this course`}
                    />
                    <span>
                        <span className="block text-[13.5px] font-semibold text-ink-800">{component.title}</span>
                        <span className="mt-0.5 block text-xs text-ink-500">{componentHint(component.key)}</span>
                    </span>
                </span>
                <span className="flex shrink-0 items-center gap-1.5">
                    <span className="tnum flex h-9 w-20 items-center justify-end rounded-lg border border-ink-100 bg-ink-50 px-2 text-[13px] text-ink-700">
                        {component.enabled ? component.weight : '—'}
                    </span>
                    <span className="text-[13px] text-ink-500">%</span>
                </span>
            </div>
            <div className="mt-3 flex items-center gap-2">
                <input
                    type="range"
                    min="0"
                    max="100"
                    value={Number.parseFloat(component.weight) || 0}
                    aria-label={`${component.title} weight`}
                    className="h-1.5 w-full appearance-none rounded-full bg-ink-100 accent-brand-600"
                    disabled
                />
            </div>
            <GradebookComponentMembers members={component.members} />
            <p className="mt-2 text-[11.5px] text-ink-400">
                {component.enabled
                    ? componentFootnote(component.key, component.weight, component.members.length)
                    : 'Not assessed on this course'}
            </p>
        </div>
    );
}
