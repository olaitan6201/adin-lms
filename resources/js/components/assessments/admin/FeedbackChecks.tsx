import { Checkbox } from '@/components/ui/checkbox';
import { Label } from '@/components/ui/label';

type Props = {
    issueReceipt: boolean;
    returnMarkedScript: boolean;
    allowCommentThread: boolean;
    showRubricBeforeSubmission: boolean;
};

const FLAGS = [
    { name: 'issue_receipt', label: 'Issue a submission receipt on upload' },
    { name: 'return_marked_script', label: 'Return the marked script with annotations' },
    { name: 'allow_comment_thread', label: 'Allow a written comment thread on each submission' },
    { name: 'show_rubric_before_submission', label: 'Allow the student to see the rubric before submitting' },
] as const;

/** The feedback and return permissions an assignment setup records. */
export function FeedbackChecks({
    issueReceipt,
    returnMarkedScript,
    allowCommentThread,
    showRubricBeforeSubmission,
}: Props) {
    const checked = {
        issue_receipt: issueReceipt,
        return_marked_script: returnMarkedScript,
        allow_comment_thread: allowCommentThread,
        show_rubric_before_submission: showRubricBeforeSubmission,
    };

    return (
        <>
            {FLAGS.map((flag) => (
                <Label key={flag.name} className="flex items-center gap-3 leading-normal">
                    <input type="hidden" name={flag.name} value="0" />
                    <Checkbox name={flag.name} value="1" defaultChecked={checked[flag.name]} />
                    {flag.label}
                </Label>
            ))}
        </>
    );
}
