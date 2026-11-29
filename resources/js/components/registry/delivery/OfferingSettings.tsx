import { Details, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';
import { modeLabels, type DeliveryOffering } from '@/types/registry/delivery';

export function OfferingSettings({
    offering,
    unpublish,
}: {
    offering: DeliveryOffering;
    unpublish: (offering: DeliveryOffering) => void;
}) {
    const label = offering.code ?? offering.external ?? 'Offering';

    return (
        <>
            <Card title="Offering record">
                <Details
                    entries={[
                        ['External reference', offering.external ?? 'Not consumed from the feed yet'],
                        ['Course', offering.code ?? 'No course record'],
                        ['Title', offering.title ?? 'No curriculum entry'],
                        ['Term', offering.term ?? 'No term set'],
                        ['Section', offering.section ?? 'Not prepared'],
                        ['Delivery mode', offering.mode ? modeLabels[offering.mode] ?? offering.mode : 'Not set'],
                        ['Allocated instructors', offering.instructors.join(', ') || 'Unassigned'],
                        ['Class sessions', String(offering.sessions)],
                    ]}
                />
            </Card>
            <Card title="Publication">
                <div className="space-y-2">
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Publication approved</span>
                        {status(
                            offering.approvedBy
                                ? `${offering.approvedBy} · ${offering.approvedAt ?? 'date not recorded'}`
                                : 'Pending',
                            offering.approvedBy ? 'emerald' : undefined,
                        )}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Instructor allocated</span>
                        {status(offering.allocated ? 'Done' : 'Pending', offering.allocated ? 'emerald' : undefined)}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Roster consumed</span>
                        {status(`${offering.students} enrolled`, 'emerald')}
                    </div>
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 p-3">
                        <span className="text-[13px] text-ink-700">Published to students</span>
                        {status(
                            offering.state === 'published' ? 'Live' : 'Not live',
                            offering.state === 'published' ? 'emerald' : 'slate',
                        )}
                    </div>
                </div>
            </Card>
            {offering.state === 'published' && (
                <Card
                    title="Unpublish this offering"
                    subtitle="Withdraws the course from students who are not yet enrolled"
                >
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        Unpublishing keeps the existing enrolments, submissions and results. Students already enrolled
                        keep access to the material they have been given, and the offering leaves the live pipeline.
                    </p>
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <Action
                            size="sm"
                            variant="danger"
                            onClick={() => unpublish(offering)}
                        >
                            Unpublish {label}
                        </Action>
                        <span className="text-[12px] text-ink-500">
                            Requires an authorised officer and re-runs the delivery lifecycle rules.
                        </span>
                    </div>
                </Card>
            )}
        </>
    );
}
