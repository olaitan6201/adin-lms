const SIZE = 104;

const STROKE = 9;

const TRACK = '#E7ECF1';

const FILL = '#10B981';

/**
 * The compliance pass ring: same geometry the prototype's ring() helper draws, with the
 * recorded run count under the percentage.
 */
export function ComplianceRing({ percent, checksRun }: { percent: number; checksRun: number }) {
    const bounded = Math.max(0, Math.min(100, percent));
    const radius = (SIZE - STROKE) / 2;
    const circumference = 2 * Math.PI * radius;
    const offset = circumference - (bounded / 100) * circumference;

    return (
        <div
            className="relative inline-flex shrink-0"
            style={{ width: SIZE, height: SIZE }}
            role="img"
            aria-label={`Checks passed ${bounded} percent`}
        >
            <svg
                className="h-full w-full -rotate-90"
                viewBox={`0 0 ${SIZE} ${SIZE}`}
            >
                <circle
                    cx={SIZE / 2}
                    cy={SIZE / 2}
                    fill="none"
                    r={radius}
                    stroke={TRACK}
                    strokeWidth={STROKE}
                />
                <circle
                    cx={SIZE / 2}
                    cy={SIZE / 2}
                    fill="none"
                    r={radius}
                    stroke={FILL}
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    strokeLinecap="round"
                    strokeWidth={STROKE}
                />
            </svg>
            <span className="absolute inset-0 flex flex-col items-center justify-center">
                <span className="text-lg font-semibold text-ink-900 tnum">{bounded}%</span>
                <span className="text-[10px] font-medium uppercase tracking-wide text-ink-400">{checksRun} run</span>
            </span>
        </div>
    );
}
