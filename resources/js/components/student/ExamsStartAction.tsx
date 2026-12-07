import { useState } from 'react';
import { Form } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';

/**
 * The one write the hall makes: ask the server to open this paper and start its clock.
 *
 * `StartAttempt` refuses with 422 when the window has closed and 409 when the cap is spent, and both can
 * move between loading this list and pressing the button. The control is therefore never pre-disabled on a
 * client guess — the press goes to the server and its own refusal sentence is printed in the page's
 * validation-feedback slot. `processing` only blocks a second press of the same start.
 */
type RefusalResponse = {
    data: string | Record<string, unknown>;
};

/** Shown when the visit returns no sentence of its own; it claims no reason the server did not give. */
const UNREAD_REFUSAL = 'The paper did not open. Reload to see its current state.';

/** The refusal copy the server sent, verbatim, or the absence word. Never a paraphrase of a real one. */
function refusalText(response: RefusalResponse): string {
    const data = response.data;

    if (typeof data !== 'object' || data === null) {
        return UNREAD_REFUSAL;
    }

    return typeof data.message === 'string' && data.message !== '' ? data.message : UNREAD_REFUSAL;
}

export function ExamsStartAction({ title, url }: { title: string; url: string }) {
    const [refusal, setRefusal] = useState('');

    function refuse(response: RefusalResponse) {
        setRefusal(refusalText(response));
        return false;
    }

    return (
        <Form
            action={url}
            method="post"
            className="flex min-w-0 flex-col items-end gap-2"
            options={{ preserveScroll: true }}
            onHttpException={refuse}
        >
            {({ errors, processing }) => {
                const feedback = refusal === '' ? errors : { ...errors, form: refusal };

                return (
                    <FormFeedback errors={feedback}>
                        <button
                            type="submit"
                            className="btn btn-primary btn-sm"
                            aria-label={`Sit now — ${title}`}
                            disabled={processing}
                        >
                            {processing ? 'Opening…' : 'Sit now'}
                        </button>
                    </FormFeedback>
                );
            }}
        </Form>
    );
}
