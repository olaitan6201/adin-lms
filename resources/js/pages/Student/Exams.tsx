import { Head } from '@inertiajs/react';
import { ExamsRegister } from '@/components/student/ExamsRegister';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Toaster } from '@/components/ui/feedback/Toaster';
import type { StudentExamsProps } from '@/types/student/exams';

const HEADER_DESCRIPTION = 'Every paper you are allowed to sit, with the window it opens and closes in.';

/**
 * The learner's exam hall. Nothing on a row decides eligibility: the register renders the read model's own
 * figures, words, tones and destinations, so a row can only offer what the start endpoint would still accept.
 * No mark, question count, answer key, breach tally or release record exists in these props: a released grade
 * is the results page's to publish.
 */
export default function Exams({ exams }: StudentExamsProps) {
    return (
        <main>
            <Head title="My examinations" />
            <PageHeader
                eyebrow="Assessment"
                title="My examinations"
                description={HEADER_DESCRIPTION}
            />
            <div className="space-y-5">
                <ExamsRegister exams={exams} />
            </div>
            <Toaster />
        </main>
    );
}
