import { Card } from '@/components/ui/layout/Card';
import { Details } from '../RecordDetails';
import type { CbtExamDetail } from '@/types/assessments/cbtDesk';

/**
 * How the sitting runs, read from the record the desk was built on. The lecturer who teaches the offering
 * changes these on the sitting's own controls page, which is where the writes are audited.
 */
export function SittingConfiguration({ blueprint }: { blueprint: CbtExamDetail }) {
    return (
        <Card title="Sitting configuration">
            <Details
                items={[
                    ['Access window opens', blueprint.opensAt],
                    ['Access window closes', blueprint.closesAt],
                    ['Attempt limit', `${blueprint.maxAttempts} ${blueprint.maxAttempts === 1 ? 'attempt' : 'attempts'}`],
                    ['Auto-submit on expiry', blueprint.timed ? 'Always' : 'Prompt only'],
                    ['Questions on the paper', `${blueprint.questions}`],
                    ['Question order', blueprint.shuffleQuestions ? 'Shuffled per candidate' : 'As built'],
                    ['Answer order', blueprint.shuffle ? 'Shuffled' : 'As written'],
                    ['Result release', blueprint.release],
                ]}
            />
            <p className="mt-3 text-xs leading-relaxed text-ink-500">
                The paper is timed from the moment the candidate starts, so each attempt carries its own expiry
                time inside the access window.
            </p>
        </Card>
    );
}
