import { Form } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type { DeliveryOffering } from '@/types/registry/delivery';

export type PublicationAction = 'publish' | 'unpublish' | 'archive';

/** What the desk says about each direction of the decision before the operator confirms it. */
const copy: Record<PublicationAction, {
    heading: string;
    submit: string;
    pending: string;
    note: (label: string) => string;
}> = {
    publish: {
        heading: 'Publish this offering',
        submit: 'Publish offering',
        pending: 'Publishing the offering…',
        note: (label) => `Publishing ${label} opens the course to its enrolled students and records you as the officer who released it. The lifecycle rechecks its structure, term, section and teaching team first.`,
    },
    unpublish: {
        heading: 'Unpublish this offering',
        submit: 'Unpublish offering',
        pending: 'Unpublishing the offering…',
        note: (label) => `Unpublishing ${label} hides the course from every student, including those already enrolled. Existing enrolments, submissions and results are kept.`,
    },
    archive: {
        heading: 'Archive this offering',
        submit: 'Archive offering',
        pending: 'Archiving the offering…',
        note: (label) => `Archiving ${label} closes the offering permanently. Enrolments, submissions, results and teaching records are kept, and the offering can no longer be published.`,
    },
};

/**
 * Opens the confirmation modal for one publication transition. Nothing is sent until the operator
 * confirms, and a refusal the server raises lands in this modal instead of under a success notice
 * that was already shown.
 */
export function confirmPublication(
    desk: Desk,
    offering: DeliveryOffering,
    action: PublicationAction,
) {
    const href = offering[action];
    if (href === null) {
        return;
    }

    desk.show({
        body: (
            <PublicationForm
                action={action}
                href={href}
                label={offering.code ?? offering.external ?? 'This offering'}
                done={desk.close}
            />
        ),
        confirm: true,
        form: 'offering-publication',
        submit: copy[action].submit,
        title: copy[action].heading,
    });
}

/** The modal body posts itself, so its own field errors can be shown where the decision is made. */
function PublicationForm({
    action,
    href,
    label,
    done,
}: {
    action: PublicationAction;
    href: string;
    label: string;
    done: () => void;
}) {
    return (
        <Form
            action={href}
            id="offering-publication"
            method="post"
            onSuccess={done}
            options={{ preserveScroll: true }}
        >
            {({ errors, processing }) => (
                <>
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        {copy[action].note(label)}
                    </p>
                    <p
                        role="alert"
                        className="text-[13px] leading-relaxed text-rose-700 empty:hidden"
                    >
                        {errors.status}
                    </p>
                    {processing && (
                        <p
                            role="status"
                            className="text-[13px] text-ink-500"
                        >
                            {copy[action].pending}
                        </p>
                    )}
                </>
            )}
        </Form>
    );
}
