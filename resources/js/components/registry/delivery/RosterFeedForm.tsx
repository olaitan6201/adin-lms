import { useState } from 'react';
import { Form } from '@inertiajs/react';
import { Icon } from '@/components/icons/Icon';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { PortalField } from '@/components/forms/PortalForm';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ReferenceOption } from '@/components/forms/referenceOptions';
import type { IntakeRoutes } from './intakeTypes';
import { templateUrl } from './intakeTypes';

/**
 * Registrar roster-feed import, submitted by the Import action in the panel footer. The feed is bound to
 * an offering the operator picks from the register lookup rather than to an identifier typed from memory,
 * and the server revalidates that pick. Rows are keyed by the upstream student identifier and revision, so
 * replaying a feed is safe and a withdrawn row revokes access without deleting recorded history.
 */
export function RosterFeedForm({
    routes,
    template,
    imported,
}: {
    routes: IntakeRoutes;
    template: string;
    imported: () => void;
}) {
    const [offering, setOffering] = useState<ReferenceOption | null>(null);

    return (
        <Form
            id="roster-feed"
            action={routes.roster}
            method="post"
            onSuccess={imported}
            options={{ preserveScroll: true }}
            className="space-y-4"
        >
            {({ processing, errors }) => (
                <FormFeedback errors={errors}>
                    <SearchableSelect
                        href={routes.offerings}
                        name="offering"
                        label="Offering"
                        hint="Every row of the feed is reconciled against this offering."
                        required
                        error={errors.offering}
                        onSelect={setOffering}
                    />
                    <PortalField
                        label="Roster feed file"
                        name="feed"
                        type="file"
                        accept=".csv,text/csv"
                        required
                        error={errors.feed}
                        aria-describedby="roster-feed-columns"
                    />
                    <p id="roster-feed-columns" className="text-[12px] leading-relaxed text-ink-500">
                        CSV up to 7.8 MB carrying the header student_id, status, revision. Rows already at the
                        revision in the sheet are ignored, so replaying the same feed changes nothing, and the
                        desk receipt reports how many enrolments changed once you choose Import.
                    </p>
                    {offering === null ? (
                        <p className="text-[12px] leading-relaxed text-ink-500">
                            Choose the offering above to download its current roster as a sheet in those three
                            columns, edit the statuses and revisions and upload it back.
                        </p>
                    ) : (
                        <a
                            className="btn btn-outline btn-sm"
                            href={templateUrl(template, offering.value)}
                            download
                        >
                            <Icon name="download" className="size-4" />
                            {`Roster sheet for ${offering.label}`}
                        </a>
                    )}
                    {processing && (
                        <p role="status" className="text-[13px] text-ink-500">
                            Reconciling the feed…
                        </p>
                    )}
                </FormFeedback>
            )}
        </Form>
    );
}
