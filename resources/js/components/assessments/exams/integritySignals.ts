import { maxSends, openChannels, type Receipt } from './integrityReceipts';
import { integritySignals, type IntegritySignal } from '@/types/student/exams';

/**
 * One observation of the sitting, carried to the hall once.
 *
 * Every kind owns its receipt, so two different observations are never collapsed into one pending send, and
 * every kind runs on the budget the visibility signal has always had: four sends, an offline hold, the wait
 * the server asks for, and the notice that tells the candidate a delivery could not be settled.
 */
export type SignalDelivery = {
    report: (signal: IntegritySignal) => void;
    resume: () => void;
    stop: () => void;
};

/** The hall records one kind once per ten seconds, so a second send inside that window buys nothing. */
const coalesceMs = 10_000;

async function post(attempt: string, signal: IntegritySignal, observation: string): Promise<Response> {
    const token = decodeURIComponent(document.cookie.match(/(?:^|; )XSRF-TOKEN=([^;]+)/)?.[1] ?? '');

    return fetch(`/attempts/${attempt}/visibility-signal`, {
        method: 'POST',
        keepalive: true,
        redirect: 'error',
        signal: AbortSignal.timeout(10000),
        headers: {
            Accept: 'application/json',
            'Content-Type': 'application/json',
            'X-XSRF-TOKEN': token,
        },
        body: JSON.stringify({ observation_id: observation, event: signal }),
    });
}

export function openSignals(
    attempt: string,
    onUnconfirmed: () => void,
    onEnded: () => void,
): SignalDelivery {
    const channels = openChannels(attempt);
    let stopped = false;

    const deliver = async (signal: IntegritySignal) => {
        const channel = channels.of(signal);
        if (!channel.receipt || channel.sending || stopped || channel.terminal || channel.timer !== undefined) {
            return;
        }

        if (channel.receipt.sends >= maxSends) {
            channels.remember(signal, null);
            onUnconfirmed();
            return;
        }

        if (!navigator.onLine) {
            return;
        }

        channel.sending = true;
        const receipt: Receipt = { id: channel.receipt.id, sends: channel.receipt.sends + 1 };
        let retryDelay = 2000 * 2 ** (receipt.sends - 1);
        channels.remember(signal, receipt);
        try {
            const response = await post(attempt, signal, receipt.id);
            if (stopped) {
                return;
            }

            if (response.status === 204) {
                channel.settledAt = Date.now();
                channels.remember(signal, null);
            } else if (response.status === 409) {
                stopped = true;
                channels.close();
                onEnded();
            } else if (response.status === 429) {
                const seconds = Number(response.headers.get('Retry-After'));
                if (Number.isFinite(seconds)) {
                    retryDelay = Math.max(retryDelay, Math.min(seconds, 120) * 1000);
                }
            } else if (response.status < 500 && ![408, 429].includes(response.status)) {
                channels.end(signal);
                channels.remember(signal, null);
                onUnconfirmed();
            }
        } catch {
            /* An ambiguous acknowledgement must reuse the receipt. */
        } finally {
            channel.sending = false;
            if (!stopped && channel.receipt) {
                if (receipt.sends >= maxSends) {
                    channels.remember(signal, null);
                    onUnconfirmed();
                } else {
                    channel.timer = window.setTimeout(() => {
                        channel.timer = undefined;
                        void deliver(signal);
                    }, retryDelay);
                }
            }
        }
    };

    const report = (signal: IntegritySignal) => {
        const channel = channels.of(signal);
        if (stopped || channel.terminal) {
            return;
        }

        if (channel.settledAt !== 0 && Date.now() - channel.settledAt < coalesceMs) {
            return;
        }

        if (!channel.receipt) {
            channels.remember(signal, { id: crypto.randomUUID(), sends: 0 });
        }

        void deliver(signal);
    };

    const resume = () => {
        // Touching a kind reads whatever receipt this tab's attempt left behind, so a reload keeps trying to
        // deliver what the hall never acknowledged instead of minting a second receipt for one observation.
        for (const signal of integritySignals) {
            if (channels.of(signal).receipt) {
                void deliver(signal);
            }
        }
    };

    resume();
    window.addEventListener('online', resume);

    return {
        report,
        resume,
        stop: () => {
            stopped = true;
            window.removeEventListener('online', resume);
            channels.cancel();
        },
    };
}
