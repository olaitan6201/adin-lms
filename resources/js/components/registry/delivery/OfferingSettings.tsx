import { Details, status } from '@/components/registry/Records';
import { Section } from '@/components/registry/Section';
import { Action } from '@/components/ui/controls/Action';
import { modeLabels, type DeliveryOffering } from '@/types/registry/delivery';
import type { AllocationLink } from './OfferingInstructorAllocation';
import { OfferingInstructorAllocation } from './OfferingInstructorAllocation';
import type { IntakeChoices } from './intakeTypes';
import type { PreparationLink } from './OfferingPreparation';
import { OfferingPreparation } from './OfferingPreparation';
import type { PublicationAction } from './OfferingPublication';
import type { StructureCopyLink } from './OfferingStructureCopy';
import { OfferingStructureCopy } from './OfferingStructureCopy';

export function OfferingSettings({
    offering,
    allocation,
    copy,
    prepare,
    choices,
    decide,
}: {
    offering: DeliveryOffering;
    allocation: AllocationLink;
    copy: StructureCopyLink;
    prepare: PreparationLink | null;
    choices: IntakeChoices;
    decide: (offering: DeliveryOffering, action: PublicationAction) => void;
}) {
    const label = offering.code ?? offering.external ?? 'Offering';
    // The lifecycle admits one direction at a time, and the links the desk served say which.
    const decision = offering.unpublish !== null ? 'unpublish' : offering.publish !== null ? 'publish' : null;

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
            {prepare !== null && (
                <OfferingPreparation
                    key={`preparation-${offering.id}`}
                    offering={offering}
                    link={prepare}
                    choices={choices}
                />
            )}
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
            {decision !== null && (
                <Section
                    summary={decision === 'unpublish' ? 'Removes student access' : 'Grants student access'}
                    subtitle="Asks for confirmation, then the delivery lifecycle decides"
                    title={decision === 'unpublish' ? 'Unpublish this offering' : 'Publish this offering'}
                >
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        {decision === 'unpublish'
                            ? 'Unpublishing keeps the existing enrolments, submissions and results. Learner access returns only when the offering is published again, and the offering leaves the live pipeline.'
                            : 'Publishing opens the course to its enrolled students and records you as the officer who released it. The structure, term, section and teaching team are rechecked first.'}
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        <Action
                            size="sm"
                            variant={decision === 'unpublish' ? 'danger' : 'primary'}
                            onClick={() => decide(offering, decision)}
                        >
                            {`${decision === 'unpublish' ? 'Unpublish ' : 'Publish '}${label}`}
                        </Action>
                        <span className="text-[12px] text-ink-500">
                            Requires an authorised officer and re-runs the delivery lifecycle rules.
                        </span>
                    </div>
                </Section>
            )}
            {offering.archive !== null && (
                <Section
                    summary="Closes the offering and keeps academic records"
                    subtitle="Asks for confirmation, then closes the offering permanently"
                    title="Archive this offering"
                >
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        Archiving closes the offering permanently. Enrolments, submissions, results and teaching
                        records are kept, and the offering can no longer be published.
                    </p>
                    <div className="flex flex-wrap items-center gap-2">
                        <Action
                            size="sm"
                            variant="danger"
                            onClick={() => decide(offering, 'archive')}
                        >
                            {`Archive ${label}`}
                        </Action>
                        <span className="text-[12px] text-ink-500">
                            Requires an authorised officer; the lifecycle rechecks the current state.
                        </span>
                    </div>
                </Section>
            )}
        </>
    );
}
