import { Link } from '@inertiajs/react';
import { names, reportPath, type Family, type Scope, type WithheldScope } from '@/components/insights/reportFamilies';
import { Card } from '@/components/ui/layout/Card';
import type { Filters } from './ReportFilters';

type Props = {
    base: string;
    filters: Filters;
    scope: string;
    scopes: Scope[];
    withheld: WithheldScope[];
    family: Family;
};

/**
 * The four reporting scopes as individually reachable tabs. The server publishes only the
 * scopes the viewer is entitled to, so a tab is never rendered disabled or empty, and the
 * scopes withheld from the viewer are stated in copy rather than hidden.
 */
export function ReportScopes({ base, filters, scope, scopes, withheld, family }: Props) {
    const active = scopes.find((item) => item.id === scope) ?? scopes[0];
    const link = (scopeId: string, measure: Family) => {
        const carried = measure === 'institution-usage' ? {} : filters;

        return reportPath(base, { ...carried, scope: scopeId, family: measure });
    };

    return (
        <Card bodyClassName="p-0">
            <nav aria-label="Reporting scopes" className="overflow-x-auto border-b border-ink-100 px-2" data-scroll>
                <ul className="flex flex-wrap gap-1 sm:flex-nowrap sm:min-w-max">
                    {scopes.map((item) => (
                        <li key={item.id}>
                            <Link
                                href={link(item.id, item.fallback)}
                                aria-current={item.id === active.id ? 'page' : undefined}
                                className={tabClass(item.id === active.id)}
                            >
                                {item.label}
                            </Link>
                        </li>
                    ))}
                </ul>
            </nav>
            <div className="min-w-0 space-y-3 p-5">
                <p className="text-[13.5px] text-ink-500">{active.blurb}</p>
                <nav aria-label="Report measures" className="flex flex-wrap gap-1.5">
                    {active.families.map((measure) => (
                        <Link
                            key={measure}
                            href={link(active.id, measure)}
                            aria-current={measure === family ? 'page' : undefined}
                            className={measure === family ? 'chip chip-active' : 'chip'}
                        >
                            {names[measure]}
                        </Link>
                    ))}
                </nav>
                {withheld.length > 0 && (
                    <ul className="space-y-1 border-t border-ink-100 pt-3 text-[12.5px] text-ink-500">
                        {withheld.map((item) => (
                            <li key={item.label}>
                                <span className="font-semibold text-ink-700">{item.label}</span>
                                {' — '}
                                {item.reason}
                            </li>
                        ))}
                    </ul>
                )}
            </div>
        </Card>
    );
}

function tabClass(selected: boolean) {
    const tone = selected ? 'border-brand-600 text-brand-800' : 'border-transparent text-ink-500 hover:text-ink-800';

    return `whitespace-nowrap border-b-2 px-3.5 py-2.5 text-sm font-medium transition-colors ${tone}`;
}
