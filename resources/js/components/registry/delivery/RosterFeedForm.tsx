import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { PortalField } from '@/components/forms/PortalForm';
import type { IntakeRoutes } from './intakeTypes';

/**
 * Registrar roster-feed import, submitted by the Import action in the panel footer. Rows are keyed by
 * the upstream student and offering identifiers, so replaying a feed is safe and a withdrawn row
 * revokes access without deleting the academic history already recorded.
 */
export function RosterFeedForm({
    routes,
    imported,
}: {
    routes: IntakeRoutes;
    imported: () => void;
}) {
    return (
        <Form
            id="roster-feed"
            action={routes.roster}
            method="post"
            onSuccess={imported}
            options={{ preserveScroll: true }}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <FormFeedback errors={errors}>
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
                        CSV up to 7.8 MB carrying the header student_id, offering_id, status, revision — the
                        Template action above hands out that header. Rows already at this revision are ignored,
                        and the desk receipt reports how many enrolments changed once you choose Import.
                    </p>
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
