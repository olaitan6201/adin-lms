import { Form } from '@inertiajs/react';
import { useState } from 'react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Section } from '@/components/registry/Section';
import type { DeliveryOffering } from '@/types/registry/delivery';

/** Where the drawer posts the source offering, and the earlier-term lookup it chooses from. */
export type StructureCopyLink = {
    href: string;
    sources: string;
};

/**
 * Structure copy as an offering action: the drawer's offering is the destination, so only the source
 * term is chosen here. `DeliveryCopy::into()` still revalidates the pair and the empty destination.
 */
export function OfferingStructureCopy({
    offering,
    link,
}: {
    offering: DeliveryOffering;
    link: StructureCopyLink;
}) {
    const [source, setSource] = useState('');
    const reason = refusal(offering);
    const subtitle = 'Bring the lessons, activities and gradebook of another term into this offering';

    if (reason !== null) {
        return (
            <Section
                summary="Not available for this offering"
                subtitle={subtitle}
                title="Reusable structure"
            >
                <p className="text-[13px] leading-relaxed text-ink-600">{reason}</p>
            </Section>
        );
    }

    return (
        <Form
            data-testid="offering-structure-copy"
            action={link.href}
            method="post"
            transform={() => ({ source_id: source })}
        >
            {({ errors, processing }) => (
                <Section
                    invalid={errors.source_id !== undefined}
                    summary="Choose a term of this course to copy from"
                    subtitle={subtitle}
                    title="Reusable structure"
                >
                    <SearchableSelect
                        name="source_id"
                        label="Copy from an earlier term"
                        href={link.sources}
                        hint="Only other terms of the same course are listed here."
                        error={errors.source_id}
                        onSelect={(option) => setSource(option?.value ?? '')}
                    />
                    <p className="text-[12px] leading-relaxed text-ink-600">
                        The chosen term keeps its own record. This offering takes a copy of its lessons,
                        assessments and gradebook, and keeps its own term, section and roster.
                    </p>
                    <button
                        className="btn btn-primary"
                        type="submit"
                        disabled={processing || source === ''}
                    >
                        {processing ? 'Copying structure…' : 'Copy structure'}
                    </button>
                </Section>
            )}
        </Form>
    );
}

/** Copy fills an empty offering, so a row that already has its own record cannot take one. */
function refusal(offering: DeliveryOffering): string | null {
    const label = offering.code ?? offering.external ?? 'This offering';

    if (offering.copied) {
        return `${label} already took its structure from an earlier term, so the desk will not copy into it a second time.`;
    }

    if (offering.lessons > 0 || offering.students > 0 || offering.sessions > 0) {
        return `${label} already holds lessons, enrolled learners or class sessions, and structure copy fills an empty offering.`;
    }

    return null;
}
