import { useState } from 'react';
import { router } from '@inertiajs/react';
import { FormFeedback } from '@/components/forms/FormFeedback';

/**
 * The one write the hall makes: ask the server to open this paper and start its clock.
 *
 * `StartAttempt` refuses with 422 when the window has closed and 409 when the cap is spent, and both can
 * move between loading this list and pressing the button. The control is therefore never pre-disabled on a
 * client guess — the press goes to the server and its own refusal sentence is printed in the page's
 * validation-feedback slot. `busy` only blocks a second press of the same start.
 *
 * A sitting that requires full screen is entered differently: the browser only grants full screen inside a
 * real press, so the gesture is spent here on the request rather than on the visit. The paper is asked for
 * first, and the start is sent only once the browser has actually handed over full screen. The press that
 * never reaches the server is the point — but the page cannot prove its own state, so what travels with the
 * visit is an attestation the server refuses to run a paper without, not a claim that anyone verified it.
 */
type RefusalResponse = {
    data: string | Record<string, unknown>;
};

/** Shown when the visit returns no sentence of its own; it claims no reason the server did not give. */
const UNREAD_REFUSAL = 'The paper did not open. Reload to see its current state.';

/** The sentence this page writes for itself, because no request was made and no server answered. */
const FULLSCREEN_REFUSED = 'This paper is sat full screen, and your browser would not grant it. '
    + 'Allow full screen (often F11), then press again. No attempt was started and no attempt was charged.';

/** The refusal copy the server sent, verbatim, or the absence word. Never a paraphrase of a real one. */
function refusalText(response: RefusalResponse): string {
    const data = response.data;

    if (typeof data !== 'object' || data === null) {
        return UNREAD_REFUSAL;
    }

    return typeof data.message === 'string' && data.message !== '' ? data.message : UNREAD_REFUSAL;
}

/**
 * Take full screen on the document root, which survives the visit to the paper.
 *
 * The root element is chosen over any page shell because a shell is unmounted by the visit that follows and
 * losing the fullscreen element drops full screen with it. A rejected promise and an unresolved request are
 * the same answer to the candidate: the paper does not open.
 */
async function enterFullscreen(): Promise<boolean> {
    if (document.fullscreenElement !== null) {
        return true;
    }

    if (!document.fullscreenEnabled) {
        return false;
    }

    try {
        await document.documentElement.requestFullscreen({ navigationUI: 'hide' });
    } catch {
        return false;
    }

    return document.fullscreenElement !== null;
}

export function ExamsStartAction({ title, url, requiresFullscreen }: {
    title: string;
    url: string;
    requiresFullscreen: boolean;
}) {
    const [refusal, setRefusal] = useState('');
    const [busy, setBusy] = useState(false);

    function openPaper() {
        const data = requiresFullscreen ? { fullscreen_confirmed: '1' } : {};
        const visit = {
            preserveScroll: true,
            onFinish: () => setBusy(false),
            onError: (errors: Record<string, string>) => setRefusal(errors.form ?? UNREAD_REFUSAL),
            onHttpException: (response: RefusalResponse) => {
                setRefusal(refusalText(response));

                return false;
            },
        };

        router.post(url, data, visit);
    }

    async function press(event: { preventDefault: () => void }) {
        event.preventDefault();

        if (busy) {
            return;
        }

        if (!requiresFullscreen) {
            setBusy(true);
            openPaper();

            return;
        }

        setBusy(true);
        const granted = await enterFullscreen();

        if (!granted) {
            setBusy(false);
            setRefusal(FULLSCREEN_REFUSED);

            return;
        }

        openPaper();
    }

    return (
        <div className="flex min-w-0 flex-col items-end gap-2">
            <FormFeedback errors={refusal === '' ? {} : { form: refusal }}>
                <button
                    type="button"
                    className="btn btn-primary btn-sm"
                    aria-label={`Sit now — ${title}`}
                    disabled={busy}
                    onClick={press}
                >
                    {busy ? 'Opening…' : 'Sit now'}
                </button>
            </FormFeedback>
        </div>
    );
}
