import { useState } from 'react';
import { ExamsRulesCard } from './ExamsRulesCard';
import { ExamsStartAction } from './ExamsStartAction';
import type { StudentExamRow } from '@/types/student/exams';

/**
 * The two writes one sittable row offers, and the fact they share.
 *
 * The start control keeps its own refusal sentence, and that sentence asks for exactly what the rules card
 * records. Reading the conditions therefore makes the sentence stale, and the form holds it in its own state,
 * so the row re-keys the control to retire it rather than paraphrasing a reply the server gave. A press that
 * is refused again after the reading raises a sentence of its own: nothing here decides eligibility, and both
 * controls still ask the server.
 */
export function ExamsRowControls({ row }: { row: StudentExamRow }) {
    const [accepted, setAccepted] = useState(false);

    if (row.start_url === null) {
        return null;
    }

    return (
        <>
            <ExamsRulesCard
                acknowledgeUrl={row.acknowledge_url}
                accepted={accepted}
                hall={row.hall}
                onAccepted={() => setAccepted(true)}
                title={row.title}
            />
            <ExamsStartAction
                key={accepted ? 'conditions-read' : 'conditions-unread'}
                requiresFullscreen={row.hall.fullscreen}
                title={row.title}
                url={row.start_url}
            />
        </>
    );
}
