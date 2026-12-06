import { useEffect, useState, type RefObject } from 'react';

/**
 * Escape on a half-written question does not throw it away.
 *
 * A dialog fires `cancel` before the overlay closes itself, and a capture listener on the document answers
 * ahead of that: while the draft differs from what is saved, the keystroke keeps the panel open and points
 * at the save row, which is where leaving on purpose is spelled out. A form nobody has touched closes as it
 * always did, and a drawer without a form never registers this at all.
 *
 * Only the drawer's own keystroke is answered. A gap dialog sits inside the form and closes on Escape first,
 * which is the behaviour the author expects of a dialog that just took an answer, so a cancel from any other
 * element is left to the element that fired it.
 */
export function useUnsavedGuard(dirty: boolean, row: RefObject<HTMLElement | null>) {
    const [held, setHeld] = useState(false);

    useEffect(() => {
        if (!dirty) {
            return;
        }

        function keepDraft(event: Event) {
            if (event.target !== row.current?.closest('dialog')) {
                return;
            }

            event.preventDefault();
            setHeld(true);
            row.current?.querySelector<HTMLButtonElement>('button')?.focus();
        }

        document.addEventListener('cancel', keepDraft, true);

        return () => {
            document.removeEventListener('cancel', keepDraft, true);
        };
    }, [dirty, row]);

    return dirty && held;
}
