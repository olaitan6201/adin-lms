import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { PortalField } from '@/components/forms/PortalForm';
import type { IntakeRoutes } from './intakeTypes';

/**
 * Registrar roster-feed replay (prototype admin-delivery-panels.js:40 `Import roster`). Rows are
 * keyed by the upstream student and offering identifiers, so replaying a feed is safe and a
 * withdrawn row revokes access without deleting the academic history already recorded.
 */
export function RosterFeedForm({ routes }: { routes: IntakeRoutes }) {
    return (
        <Form
            action={routes.roster}
            method="post"
            options={{ preserveScroll: true }}
            className="space-y-3"
        >
            {({ processing, errors }) => (
                <FormFeedback errors={errors}>
                    <p className="text-[13px] leading-relaxed text-ink-600">
                        CSV with the header student_id,offering_id,status,revision, up to 7.8 MB. Older
                        revisions are ignored; the desk receipt reports how many enrolments changed.
                    </p>
                    <PortalField
                        label="Registrar export"
                        name="feed"
                        type="file"
                        accept=".csv,text/csv"
                        required
                        error={errors.feed}
                    />
                    <button
                        className="btn btn-primary"
                        type="submit"
                        disabled={processing}
                    >
                        Replay feed
                    </button>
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
