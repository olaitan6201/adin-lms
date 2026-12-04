import { Card } from '@/components/ui/layout/Card';
import type { AttendanceBand } from '@/types/lecturer/attendance';

interface DistributionProps {
    bands: readonly AttendanceBand[];
    below: number;
}

export function AttendanceBands({ bands, below }: DistributionProps) {
    const total = bands.reduce((sum, band) => sum + band.count, 0);

    return (
        <Card
            title="Attendance distribution"
            subtitle="Students by attendance band across the semester"
        >
            {bands.map((band) => (
                <div key={band.label} className="grid grid-cols-[minmax(0,1fr)_48px] items-center gap-3 py-1.5">
                    <div>
                        <p className="mb-1 text-[13px] font-medium text-ink-700">{band.label}</p>
                        <div className="h-2 w-full overflow-hidden rounded-full bg-ink-100">
                            <div
                                className="h-full rounded-full"
                                style={{
                                    width: `${total === 0 ? 0 : (band.count / total) * 100}%`,
                                    backgroundColor: band.color,
                                }}
                            />
                        </div>
                    </div>
                    <span className="tnum text-right text-[13px] font-semibold text-ink-800">{band.count}</span>
                </div>
            ))}
            <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50/60 p-3.5">
                <p className="text-[13px] font-semibold text-amber-900">
                    {below} {below === 1 ? 'student' : 'students'} below 50%
                </p>
                <p className="mt-1 text-xs leading-relaxed text-amber-800/90">
                    Heads of department are notified for students below the threshold, and the register
                    export is attached to that notification.
                </p>
            </div>
        </Card>
    );
}
