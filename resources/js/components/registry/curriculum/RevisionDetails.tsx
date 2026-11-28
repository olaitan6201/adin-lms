import { Field } from '@/components/registry/Desk';
import { Card } from '@/components/ui/layout/Card';
import { Note } from '@/components/ui/feedback/Note';
import type { ProgrammeVersion, CurriculumRevision } from '@/types/registry/curriculum';

export function RevisionDetails({
    revision,
    programme,
}: {
    revision: CurriculumRevision;
    programme: ProgrammeVersion;
}) {
    return (
        <>
            <Card title="Programme outcomes">
                {revision.outcomes.length ? (
                    <ul className="space-y-2">
                        {revision.outcomes.map((outcome, index) => (
                            <li key={index} className="rounded-lg border border-ink-100 p-3 text-[13px] text-ink-600">
                                <span className="font-semibold text-ink-800">PO{index + 1}</span> {outcome}
                            </li>
                        ))}
                    </ul>
                ) : (
                    <p>No outcomes recorded for this programme.</p>
                )}
                {revision.state === 'draft' && (
                    <Field
                        label="Draft outcomes (one per line)"
                        type="textarea"
                        required
                        value={revision.outcomes.join('\n')}
                    />
                )}
            </Card>
            <Note tone="emerald">
                Each mapping change is versioned. QA reports the approved structure for the current session.
            </Note>
            <Card title="Revision history">
                <ul>
                    {programme.revisions.map((r) => (
                        <li key={r.number}>
                            v{r.number} {r.state}
                            {r.approved && ` · ${r.approved}`}
                        </li>
                    ))}
                </ul>
            </Card>
        </>
    );
}
