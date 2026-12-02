import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { SearchableMultiSelect } from '@/components/forms/SearchableMultiSelect';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import { Icon } from '@/components/icons/Icon';
import { Section } from '@/components/registry/Section';
import { Tooltip } from '@/components/ui/overlays/Tooltip';
import type { AllocationMember, DeliveryOffering } from '@/types/registry/delivery';

/** Where the drawer posts the team and the staff directory it chooses from. */
export type AllocationLink = {
    href: string;
    lecturers: string;
};

/**
 * What an allocation grants, stated instead of a scope picker: the desk has no class-level authority,
 * so a choice between scopes would offer something the server would ignore.
 */
const accessFacts: { label: string; detail: string }[] = [
    {
        label: 'What it grants',
        detail: 'the person teaches this offering and reaches its material, gradebook, register and delivery links',
    },
    {
        label: 'What it does not',
        detail: 'another offering, the department or the institution stay outside what this person can reach',
    },
    {
        label: 'Lead and assistant',
        detail: 'both carry the same offering access; the lead is the name the register and approvals show',
    },
    {
        label: 'When it ends',
        detail: 'removing the person here withdraws the access, and the teaching history stays',
    },
];

export function OfferingInstructorAllocation({
    offering,
    link,
}: {
    offering: DeliveryOffering;
    link: AllocationLink;
}) {
    const [lead, setLead] = useState<ReferenceOption | null>(offering.lead === null ? null : toOption(offering.lead));
    const [assistants, setAssistants] = useState(offering.assistants.map(toOption));
    const ids = assistants.map((option) => option.value);

    return (
        <Form
            id="offering-allocation"
            action={link.href}
            method="post"
            transform={() => ({ assistant_ids: ids, lead_lecturer_id: lead?.value ?? '' })}
        >
            {({ errors }) => (
                <Section
                    defaultOpen
                    invalid={Object.keys(errors).length > 0}
                    subtitle="Name the lead instructor and the teaching assistants for this offering"
                    summary={summary(lead?.label ?? 'No lead chosen', assistants.map((option) => option.label))}
                    title="Instructor allocation"
                >
                    <SearchableSelect
                        name="lead_lecturer_id"
                        label="Lead instructor"
                        href={link.lecturers}
                        hint="One lecturer answers for the offering, and that name is shown on the register."
                        initialValue={lead?.value ?? ''}
                        initialLabel={lead?.label ?? ''}
                        error={errors.lead_lecturer_id}
                        onSelect={(option: ReferenceOption | null) => setLead(option)}
                    />
                    <SearchableMultiSelect
                        label="Teaching assistants"
                        href={link.lecturers}
                        hint="Other staff who teach this offering. Remove a name to withdraw that person."
                        initial={assistants}
                        error={errors.assistant_ids ?? errors['assistant_ids.0']}
                        onChange={setAssistants}
                    />
                    <div className="flex items-center justify-between gap-3 rounded-lg bg-ink-50 px-3 py-2.5">
                        <p className="text-[12px] leading-relaxed text-ink-700">
                            Saving this card changes who teaches the offering
                        </p>
                        <Tooltip content={<AccessFacts />} side="left">
                            <button
                                className="btn btn-ghost btn-sm size-7 shrink-0 p-0"
                                type="button"
                                aria-label="What this allocation grants and when it ends"
                            >
                                <Icon aria-hidden="true" className="size-4" name="info" />
                            </button>
                        </Tooltip>
                    </div>
                </Section>
            )}
        </Form>
    );
}

/** The collapsed header has to say who teaches the offering without opening the card. */
function summary(lead: string, assistants: string[]): string {
    const shown = assistants.slice(0, 3).join(', ');
    const more = assistants.length > 3 ? ` and ${assistants.length - 3} more` : '';
    const team = assistants.length === 0
        ? 'no assistants'
        : `${assistants.length} assistant${assistants.length === 1 ? '' : 's'}: ${shown}${more}`;

    return `${lead} · ${team}`;
}

function toOption(member: AllocationMember): ReferenceOption {
    return { value: member.id, label: member.name, description: member.name };
}

/** The card collects two names, so what the allocation grants is stated on demand rather than above them. */
function AccessFacts() {
    return (
        <dl className="grid gap-2">
            {accessFacts.map((fact) => (
                <div key={fact.label}>
                    <dt className="font-semibold">{fact.label}</dt>
                    <dd className="m-0 text-ink-300">{fact.detail}</dd>
                </div>
            ))}
        </dl>
    );
}
