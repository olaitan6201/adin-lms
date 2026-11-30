import { Disclosure } from '@/components/ui/controls/Disclosure';
import { ReportTable } from '@/components/reports/ReportTable';
import { UsageMeasures } from '@/components/reports/UsageMeasures';
import { descriptions, names, type ReportProps } from './reportFamilies';

export function ReportResults({
    family,
    reportScope,
    limitMessage,
    columns,
    table,
}: Pick<ReportProps, 'family' | 'reportScope' | 'limitMessage' | 'columns' | 'table'>) {
    return (
        <section aria-labelledby="report-title" className="card min-w-0 space-y-4 p-5">
            <h2 id="report-title" tabIndex={-1} className="text-base font-semibold tracking-[-0.01em] text-ink-900">
                {names[family]}
            </h2>
            {reportScope && <p>{descriptions[family]}</p>}
            {!limitMessage && reportScope && (
                <>
                    {Object.keys(table.totals).length > 0 && (
                        <Disclosure label="Activity totals">
                            <dl className="grid gap-2 py-3 sm:grid-cols-3">
                                {Object.entries(table.totals).map(([key, value]) => (
                                    <div key={key}>
                                        <dt>{key}</dt>
                                        <dd className="font-semibold">{value}</dd>
                                    </div>
                                ))}
                            </dl>
                        </Disclosure>
                    )}
                    {family === 'institution-usage' && <UsageMeasures rows={table.rows} />}
                    {family !== 'institution-usage' && table.rows.length > 0 && (
                        <p id="scroll-hint" className="text-sm text-muted-foreground sm:hidden">
                            Scroll the table sideways to see every column.
                        </p>
                    )}
                    {table.rows.length > 0 && (
                        <ReportTable
                            title={names[family]}
                            columns={columns}
                            rows={table.rows}
                            usage={family === 'institution-usage'}
                        />
                    )}
                </>
            )}
        </section>
    );
}
