import type { SignalDelivery } from './integritySignals';

/**
 * The tab-switch half of the lockdown, which is the half the hall has always had.
 *
 * The receipt, its durability and its delivery budget belong to `integritySignals`; this owns only the browser
 * event that says the paper stopped being the visible page, and the return to the foreground that nudges a send
 * the page could not complete while it was away.
 */
export function observeVisibility(signals: SignalDelivery): () => void {
    const changed = () => {
        if (document.hidden) {
            signals.report('exam.page_hidden');
            return;
        }

        signals.resume();
    };

    document.addEventListener('visibilitychange', changed);

    return () => {
        document.removeEventListener('visibilitychange', changed);
    };
}
