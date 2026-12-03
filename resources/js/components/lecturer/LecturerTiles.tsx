import { Sparkline } from '@/components/overview/Charts';
import { StatTile } from '@/components/ui/data-display/StatTile';
import type { LecturerOverviewTile } from '@/types/lecturer/overview';

/** Sparklines are decoration; the tile text carries every measured value. */
const SPARK_COLOR = '#10B981';

function tileValue(value: string | null) {
    if (value === null) {
        return <span className="text-base text-ink-600">Not available</span>;
    }

    return value;
}

function tileSpark(tile: LecturerOverviewTile) {
    if (!tile.spark || tile.spark.values.length < 2) {
        return null;
    }

    return (
        <span aria-hidden="true" className="block">
            <Sparkline
                color={SPARK_COLOR}
                values={tile.spark.values}
            />
        </span>
    );
}

export function LecturerTiles({ tiles }: { tiles: readonly LecturerOverviewTile[] }) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 [&_.kpi-label]:text-ink-500">
            {tiles.map((tile) => (
                <StatTile
                    key={tile.id}
                    label={tile.label}
                    value={tileValue(tile.value)}
                    figure={tile.figure}
                    figureLabel={tile.figureLabel}
                    delta={tile.change}
                    deltaTone={tile.changeTone ?? undefined}
                    deltaLabel={tile.changeLabel}
                    icon={tile.icon}
                >
                    {tileSpark(tile)}
                </StatTile>
            ))}
        </div>
    );
}
