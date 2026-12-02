import { Details, status } from '@/components/registry/Records';
import { Section } from '@/components/registry/Section';
import { Action } from '@/components/ui/controls/Action';
import { modeLabels, type DeliveryOffering } from '@/types/registry/delivery';
import type { AllocationLink } from './OfferingInstructorAllocation';
import { OfferingInstructorAllocation } from './OfferingInstructorAllocation';
import type { StructureCopyLink } from './OfferingStructureCopy';
import { OfferingStructureCopy } from './OfferingStructureCopy';

export function OfferingSettings({
    offering,
    allocation,
    copy,
    unpublish,
}: {
    offering: DeliveryOffering;
    allocation: AllocationLink;
    copy: StructureCopyLink;
    unpublish: (offering: DeliveryOffering) => void;
}) {
    const label = offering.code ?? offering.external ?? 'Offering';

    return (
        <>
            <Section
                summary={`${label} · ${offering.term ?? 'no term'}`}
                title="Offering record"
            >
                <Details
                    entries={[
                        ['External reference', offering.external ?? 'Not consumed from the feed yet'],
                        ['Course', offering.code ?? 'No course record'],
                        ['Title', offering.title ?? 'No curriculum entry'],
                        ['Term', offering.term ?? 'No term set'],
                        ['Section', offering.section ?? 'Not prepared'],
                        ['Delivery mode', offering.mode ? modeLabels[offering.mode] ?? offering.mode : 'Not set'],
                        ['Class sessions', String(offering.sessions)],
                    ]}
                />
            </Section>
            {/* The drawer body is built once per opening, so each section is keyed by the offering it
                belongs to and its pickers start from that offering's saved team. */}
            <OfferingInstructorAllocation
                key={`allocation-${offering.id}`}
                offering={offering}
                link={allocation}
            />
            <OfferingStructureCopy
                key={`structure-copy-${offering.id}`}
                offering={offering}
                link={copy}
            />
            <Section
                summary={`${offering.state === 'published' ? 'Live' : 'Not live'} · ${offering.students} enrolled`}
                title="Publication"
            >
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
            </Section>
            {offering.state === 'published' && (
                <Section
                    summary="Removes student access"
                    subtitle="Hides the offering from every student, enrolled or not"
                    title="Unpublish this offering"
                >
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        Unpublishing keeps the existing enrolments, submissions and results. Learner access returns
                        only when the offering is published again, and the offering leaves the live pipeline.
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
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
                </Section>
            )}
        </>
    );
}
