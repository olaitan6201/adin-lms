import { Note } from '@/components/ui/feedback/Note';
import type { OriginalityNotice } from '@/types/assessments/originality';

/**
 * What the platform tells a learner about originality checking, beside the hand-in form.
 *
 * All three sentences are the server's, from `App\Services\Integrity\OriginalityNotice`, and they are shown
 * unchanged. This is the whole of it: no figure, no matched pair, no other student's work and no promise the
 * installation cannot keep, because what a comparison found is read by the marker through the marking door.
 */
export function OriginalityPractice({ notice }: { notice: OriginalityNotice }) {
    return (
        <section aria-label="Originality checking">
            <Note>
                <span className="block font-medium">{notice.headline}</span>
                <span className="mt-1 block">{notice.detail}</span>
                {notice.limitation && (
                    <span className="mt-1 block">{notice.limitation}</span>
                )}
            </Note>
        </section>
    );
}
