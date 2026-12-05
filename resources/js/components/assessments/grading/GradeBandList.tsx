import { Badge } from '@/components/ui/data-display/Badge';

export type GradeBand = {
    grade: string;
    range: string;
    points: string;
};

const TONES: Record<string, string> = {
    A: 'emerald',
    B: 'sky',
    C: 'slate',
    D: 'amber',
    E: 'amber',
    F: 'rose',
};

/** Read-only A–F bands: the grade, its percentage range and the points it carries. */
export function GradeBandList({ bands }: { bands: GradeBand[] }) {
    return (
        <div className="space-y-2">
            {bands.map((band) => (
                <div
                    key={`${band.grade}-${band.range}`}
                    className="flex items-center justify-between gap-3 py-1.5"
                >
                    <span className="flex items-center gap-2">
                        <Badge tone={TONES[band.grade] ?? 'slate'}>{band.grade}</Badge>
                        <span className="text-[13px] text-ink-600">{band.range}</span>
                    </span>
                    <span className="tnum text-[13px] font-medium text-ink-700">
                        {`${band.points} point(s)`}
                    </span>
                </div>
            ))}
        </div>
    );
}
