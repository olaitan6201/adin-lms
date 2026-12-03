import { Section } from '@/components/overview/AdminOverviewSection';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerStudentBands } from '@/types/lecturer/courses';

export function StudentBands({ students }: { students: LecturerStudentBands | null }) {
    if (students === null) {
        return (
            <Section title="Your students">
                <EmptyState
                    icon="users"
                    title="No students are enrolled yet"
                    description="Bands appear once students are registered on your courses."
                />
            </Section>
        );
    }

    if (students.unbanded === students.total) {
        return (
            <Section title="Your students" subtitle={students.subtitle}>
                <EmptyState
                    icon="chart"
                    title="No released results yet"
                    description="Bands appear once approved results have been published to students."
                />
            </Section>
        );
    }

    return (
        <Section title="Your students" subtitle={students.subtitle}>
            <ul className="space-y-3">
                {students.bands.map((band) => (
                    <li key={band.key}>
                        <div className="mb-1 flex items-center justify-between gap-3">
                            <span className="text-[13px] font-medium text-ink-700">{band.label}</span>
                            <span className="tnum text-[13px] font-semibold text-ink-800">{band.count}</span>
                        </div>
                        <div className="h-2 overflow-hidden rounded-full bg-ink-100" aria-hidden="true">
                            <div
                                className="h-full rounded-full"
                                style={{
                                    width: `${(band.count / students.total) * 100}%`,
                                    backgroundColor: band.color,
                                }}
                            />
                        </div>
                    </li>
                ))}
            </ul>
            {students.unbanded > 0 && (
                <p className="mt-3 text-xs text-ink-500">No released result yet — {students.unbanded}</p>
            )}
            <p className="mt-3 text-xs leading-relaxed text-ink-500">{students.basis}</p>
        </Section>
    );
}
