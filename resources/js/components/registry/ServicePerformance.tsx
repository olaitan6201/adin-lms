import { Records, status } from './Records';

type PerformanceMetric = {
    metric: string;
    value: string;
    target: string;
    state: string;
};

export function ServicePerformance({ metrics }: { metrics: PerformanceMetric[] }) {
    return (
        <Records
            title="Service performance"
            subtitle="Measured against the agreed targets"
            columns={['Metric', 'Observed', 'Target', 'Status']}
            rows={metrics.map((metric) => [
                <span key="metric" className="font-medium text-ink-800">
                    {metric.metric}
                </span>,
                <span key="value" className="text-[13px] tnum">
                    {metric.value}
                </span>,
                <span key="target" className="text-[13px] text-ink-500">
                    {metric.target}
                </span>,
                metric.state === 'good' ? status('On target', 'emerald') : status('Watch', 'amber'),
            ])}
        />
    );
}