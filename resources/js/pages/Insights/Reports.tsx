import { Head, Link, usePage } from '@inertiajs/react';
import { reportPath, reportSummary, type Family, type ReportProps } from '@/components/insights/reportFamilies';
import { ReportResults } from '@/components/insights/ReportResults';
import { ReportFilters } from '@/components/reports/ReportFilters';
import { ReportScopes } from '@/components/reports/ReportScopes';
import { Button } from '@/components/ui/button';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';

export default function Reports({
    family,
    scope,
    scopes,
    withheldScopes,
    audience,
    reportScope,
    filters,
    options,
    columns,
    table,
    limitMessage,
}: ReportProps) {
    const page = usePage();
    const base = page.url.split('?')[0];
    const active = Object.keys(filters).length;
    const link = (target: string, measure: Family) => {
        const carried = measure === 'institution-usage' ? {} : filters;

        return reportPath(target, { ...carried, scope, family: measure });
    };
    const summary = reportSummary(family, reportScope, limitMessage, table.rows.length, active);

    return (
        <main className="w-full min-w-0 space-y-5">
            <Head title="Reports and analytics" />
            <PageHeader
                eyebrow="Reporting and analytics"
                title="Reports and analytics"
                description="The same measures read at four scopes, from the institution down to one student."
                actions={
                    !limitMessage && (
                        <>
                            <Button asChild variant="outline">
                                <a href={link('/reports/export/pdf', family)}>Download PDF</a>
                            </Button>
                            <Button asChild variant="outline">
                                <a href={link('/reports/export/xlsx', family)}>Download Excel</a>
                            </Button>
                        </>
                    )
                }
            />
            <div className="space-y-1">
                <p className="text-sm text-ink-600">Reading as {audience}{reportScope ? ` · ${reportScope}` : ''}</p>
                <p className="text-sm font-semibold" role={limitMessage ? 'alert' : 'status'}>{summary}</p>
                {!reportScope && <p>Contact your academic office if you expected access to course reports.</p>}
                {active > 0 && (
                    <Link className="inline-block py-1 underline" href={reportPath(base, { scope, family })}>
                        Clear {active} applied {active === 1 ? 'filter' : 'filters'}
                    </Link>
                )}
            </div>
            <ReportScopes
                base={base}
                filters={filters}
                scope={scope}
                scopes={scopes}
                withheld={withheldScopes}
                family={family}
            />
            {options && reportScope && (
                <ReportFilters
                    key={reportPath(base, { scope, family, ...filters })}
                    path={base}
                    scope={scope}
                    filters={filters}
                    options={options}
                    family={family}
                />
            )}
            <ReportResults
                family={family}
                reportScope={reportScope}
                limitMessage={limitMessage}
                columns={columns}
                table={table}
            />
            <Note>
                Every figure can be exported as PDF or Excel. An export carries exactly the rows this reporting scope can read.
            </Note>
        </main>
    );
}
