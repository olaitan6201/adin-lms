import { StatTile } from '@/components/ui/data-display/StatTile';
import type { StudentResultTile } from '@/types/student/results';

/**
 * The standing band: one tile per measure the server backs, at the prototype's 1/2/4 widths. A measure
 * with no source arrives as a tile whose value is the server's own `—`, never as a painted zero.
 */
export function ResultsStandingBand({ tiles }: { tiles: readonly StudentResultTile[] }) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4">
            {tiles.map((tile) => (
                <StatTile
                    key={tile.label}
                    deltaLabel={tile.hint}
                    label={tile.label}
                    value={tile.value}
                />
            ))}
        </div>
    );
}
