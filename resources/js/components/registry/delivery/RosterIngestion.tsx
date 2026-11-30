import { type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { Records, Metrics, status } from '@/components/registry/Records';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { Card } from '@/components/ui/layout/Card';
import { enrolmentLabels, type DeliveryDeskData, type DeliveryRoster } from '@/types/registry/delivery';

const enrolmentTones: Record<string, string> = {
    registered: 'emerald',
    withdrawn: 'rose',
};

export function RosterIngestion({
    routes,
    roster,
}: {
    routes: DeliveryDeskData['routes'];
    roster: DeliveryRoster | null;
}) {
    function submit(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const offering = String(data.get('offering') ?? '').trim();

        if (offering === '') {
            return;
        }

        router.get(routes.page, { offering }, { preserveScroll: true });
    }

    return (
        <>
            <Card
                title="Roster ingestion"
                subtitle="Pick an offering consumed from the institutional enrolment feed to read its roster"
            >
                <form className="flex flex-wrap items-end gap-3" onSubmit={submit}>
                    <div className="min-w-64 flex-1">
                        <SearchableSelect
                            href={routes.offerings}
                            name="offering"
                            label="Offering"
                            hint="Search by external reference, course code or title"
                            initialValue={roster?.offering.external ?? undefined}
                            initialLabel={roster?.offering.course ?? undefined}
                        />
                    </div>
                    <button className="btn btn-primary" type="submit">
                        Load roster
                    </button>
                </form>
            </Card>
            {roster === null && (
                <EmptyState
                    title="No offering selected"
                    description="Choose an offering above to read the enrolments consumed from the feed."
                />
            )}
            {roster !== null && (
                <Records
                    title="Enrolment roster"
                    subtitle={`${roster.offering.course} · ${roster.rows.length} feed records`}
                    rowKeys={roster.rows.map((row) => `${row.matric ?? 'no-matric'}-${row.name}`)}
                    actions={status(roster.offering.external ?? 'No external reference', 'sky')}
                    columns={['Matric number', 'Student', 'Programme', 'Status', 'Recorded']}
                    rows={roster.rows.map((row) => [
                        <span key="matric" className="font-mono text-[12px] text-ink-700">
                            {row.matric ?? 'Not issued'}
                        </span>,
                        <span key="name" className="font-medium text-ink-800">
                            {row.name}
                        </span>,
                        <span key="programme" className="text-[13px] text-ink-600">
                            {row.programme ?? 'No session yet'}
                        </span>,
                        status(enrolmentLabels[row.status] ?? row.status, enrolmentTones[row.status]),
                        <span key="recorded" className="text-[13px] text-ink-600">
                            {row.enrolledAt ?? 'Not recorded'}
                        </span>,
                    ])}
                >
                    <Metrics rows={roster.metrics} />
                </Records>
            )}
        </>
    );
}
