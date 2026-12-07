import { StatTile } from '@/components/ui/data-display/StatTile';
import type { StudentOverviewTile } from '@/types/student/overview';

/** A tile with no measured figure still occupies its slot so the band stays four-up. */
function tileValue(value: string | null) {
    if (value === null) {
        return <span className="text-base text-ink-600">Not available</span>;
    }

    return value;
}

export function StudentTiles({ tiles }: { tiles: readonly StudentOverviewTile[] }) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {tiles.map((tile) => (
                <StatTile
                    key={tile.id}
                    label={tile.label}
                    value={tileValue(tile.value)}
                    delta={tile.change}
                    deltaTone={tile.changeTone ?? undefined}
                    deltaLabel={tile.changeLabel}
                    icon={tile.icon}
                />
            ))}
        </div>
    );
}
