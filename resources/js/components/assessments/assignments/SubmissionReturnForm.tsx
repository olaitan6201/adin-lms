import { Label } from '@/components/ui/label';
import { ValidatedInput } from '../ValidatedFields';
import { Post } from '../Post';

export function SubmissionReturnForm({ url, onSuccess, returnMarkedScript }: {
    url: string;
    onSuccess: () => void;
    returnMarkedScript: boolean;
}) {
    return (
        <Post url={url} button="Return feedback" onSuccess={onSuccess}>
            <p>The saved mark and feedback will be returned to this revision’s recipients.</p>
            {returnMarkedScript && (
                <>
                    <Label className="grid min-w-0 gap-2 leading-normal">
                        Marked copy (.pdf or .txt)
                        <ValidatedInput type="file" name="script" accept=".pdf,.txt" />
                    </Label>
                    <p className="text-sm text-ink-500">Optional. Leave empty to keep any marked copy already saved.</p>
                </>
            )}
        </Post>
    );
}
