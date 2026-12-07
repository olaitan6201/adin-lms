type ProgressRingProps = {
    /** Completion percentage, clamped to 0–100. */
    value: number;
    size?: number;
    stroke?: number;
    /** Usually the course code; it also belongs in the accessible name. */
    sublabel?: string;
    /** Accessible name prefix. */
    label?: string;
};

/** Four decimals keeps the dash attributes stable across renders of the same value. */
const PRECISION = 4;

function boundedPercent(value: number): number {
    return Math.max(0, Math.min(100, Number(value) || 0));
}

function roundArc(value: number): number {
    return Number(value.toFixed(PRECISION));
}

/** The ring is the only carrier of the figure, so the name repeats the course code. */
function ringName(label: string, sublabel: string | undefined, percent: number): string {
    if (!sublabel) {
        return `${label}, ${percent} percent`;
    }

    return `${label}, ${sublabel}, ${percent} percent`;
}

/**
 * A completed-course measurement drawn as a static arc from twelve o'clock. The value is also text,
 * so the arc-to-track contrast carries nothing on its own. Not focusable, not animated.
 */
export function ProgressRing({
    value,
    size = 96,
    stroke = 9,
    sublabel,
    label = 'Course progress',
}: ProgressRingProps) {
    const percent = boundedPercent(value);
    const shown = Math.round(percent);
    const centre = size / 2;
    const radius = (size - stroke) / 2;
    const circumference = roundArc(2 * Math.PI * radius);
    const offset = roundArc(circumference * (1 - percent / 100));

    return (
        <div
            className="relative inline-flex shrink-0"
            style={{ width: size, height: size }}
            role="img"
            aria-label={ringName(label, sublabel, shown)}
        >
            <svg
                className="h-full w-full -rotate-90"
                viewBox={`0 0 ${size} ${size}`}
            >
                <circle
                    className="stroke-ink-100"
                    cx={centre}
                    cy={centre}
                    fill="none"
                    r={radius}
                    strokeWidth={stroke}
                />
                <circle
                    className="stroke-brand-500"
                    cx={centre}
                    cy={centre}
                    fill="none"
                    r={radius}
                    strokeDasharray={circumference}
                    strokeDashoffset={offset}
                    strokeLinecap="round"
                    strokeWidth={stroke}
                />
            </svg>
            <span aria-hidden="true" className="absolute inset-0 flex flex-col items-center justify-center">
                <span className="text-lg font-semibold text-ink-900 tnum">{shown}%</span>
                {sublabel && (
                    <span className="text-[10px] font-medium uppercase tracking-wide text-ink-500">{sublabel}</span>
                )}
            </span>
        </div>
    );
}
