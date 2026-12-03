import { Section } from '@/components/overview/AdminOverviewSection';
import { AreaChart } from '@/components/overview/Charts';
import { PercentageBars } from '@/components/overview/PercentageBars';
import { Disclosure } from '@/components/ui/controls/Disclosure';
import { Table } from '@/components/ui/data-display/Table';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { LecturerPerformance, LecturerPerformanceSeries } from '@/types/lecturer/overview';

const SERIES_COLOR = '#10B981';

function weeklyRows(series: LecturerPerformanceSeries) {
    return series.labels.map((label, index) => [
        <span key="week" className="text-[13px] text-ink-600">
            {label}
        </span>,
        <span key="score" className="tnum text-[13px] font-medium text-ink-800">
            {series.values[index]}%
        </span>,
    ]);
}

/** The chart's text alternative, shown in the disclosure and directly below `sm`. */
function WeeklyValues({ series }: { series: LecturerPerformanceSeries }) {
    return (
        <Table
            columns={['Week', 'Mean score (%)']}
            rows={weeklyRows(series)}
            rowKeys={series.labels}
            caption="Mean score by week"
        />
    );
}

function WeeklyTrend({ series, basis }: { series: LecturerPerformanceSeries; basis: string }) {
    const first = series.values[0];
    const last = series.values[series.values.length - 1];
    const firstWeek = series.labels[0];
    const lastWeek = series.labels[series.labels.length - 1];

    return (
        <figure className="min-w-0">
            <figcaption className="mb-3 text-xs leading-relaxed text-ink-500">
                {basis} Plotted from {firstWeek} ({first}%) to {lastWeek} ({last}%).
            </figcaption>
            <div className="hidden sm:block">
                <AreaChart
                    labels={series.labels}
                    pointLabels={series.pointLabels}
                    values={series.values}
                    color={SERIES_COLOR}
                    height={190}
                    label="Mean score by week"
                    unit="%"
                />
                <div className="mt-3">
                    <Disclosure label="View weekly values">
                        <WeeklyValues series={series} />
                    </Disclosure>
                </div>
            </div>
            <div className="sm:hidden">
                <WeeklyValues series={series} />
            </div>
        </figure>
    );
}

export function ClassPerformance({ performance }: { performance: LecturerPerformance }) {
    const { subtitle, series, rates, basis } = performance;
    const hasSeries = series !== null && series.values.length >= 2;
    const hasRates = rates.length > 0;

    return (
        <Section title="Class performance" subtitle={subtitle}>
            {hasSeries || hasRates ? (
                <div className="space-y-5">
                    {hasSeries && (
                        <WeeklyTrend series={series} basis={basis} />
                    )}
                    {hasRates && <PercentageBars items={rates} />}
                    {hasRates && !hasSeries && (
                        <p className="text-xs leading-relaxed text-ink-500">{basis}</p>
                    )}
                </div>
            ) : (
                <EmptyState
                    icon="chart"
                    title="No released results yet"
                    description="Class performance is calculated from approved results that have been published to students."
                />
            )}
        </Section>
    );
}
