import { Section } from '@/components/overview/AdminOverviewSection';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerWorkloadRow } from '@/types/lecturer/courses';

export function TeachingWorkload({ rows }: { rows: readonly LecturerWorkloadRow[] }) {
    return (
        <Section
            title="Teaching workload"
            subtitle="Contact hours and assessment load this semester"
        >
            {rows.length === 0 ? (
                <EmptyState
                    icon="clock"
                    title="No teaching workload this semester"
                    description="Contact hours, scripts to mark and examination sittings appear here once a course is allocated to you."
                />
            ) : (
                <ul className="divide-y divide-ink-100">
                    {rows.map((row) => (
                        <li key={row.label} className="flex items-center justify-between gap-3 py-2.5">
                            <span className="text-[13px] text-ink-600">{row.label}</span>
                            <span className="tnum text-[13px] font-semibold text-ink-800">{row.value}</span>
                        </li>
                    ))}
                </ul>
            )}
        </Section>
    );
}
