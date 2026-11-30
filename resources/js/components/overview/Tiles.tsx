import { StatTile } from '@/components/ui/data-display/StatTile';
import { Sparkline } from './Charts';
import type { AdminOverviewTile } from '@/types/insights/adminOverview';

export function Tiles({ items }: { items: readonly AdminOverviewTile[] }) {
    return (
        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2 xl:grid-cols-4 [&_.kpi-label]:text-ink-500">
            {items.map(({ spark, value, delta, deltaLabel, ...tile }) => (
                <StatTile
                    key={tile.label}
                    {...tile}
                    value={value ?? <span className="text-base text-ink-600">Not available</span>}
                    delta={delta}
                    deltaTone={delta?.trim().startsWith('-') ? 'down' : 'up'}
                    deltaLabel={deltaLabel && <span className="text-ink-500">{deltaLabel}</span>}
                >
                    {spark.values.length > 1 && <Sparkline {...spark} />}
                </StatTile>
            ))}
        </div>
    );
}
