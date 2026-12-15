import type { IntegritySignal } from '@/types/student/exams';

/**
 * The page's receipts, one per kind of observation.
 *
 * A receipt is minted before the send and dropped only once the hall has answered with it, so a response lost
 * in transit is replayed under the same identifier rather than counted twice. It is held in `sessionStorage`
 * against the attempt this tab is sitting: that survives a reload and does not survive another tab, which is
 * exactly the reach a page has over its own sitting.
 */
export type Receipt = {
    id: string;
    sends: number;
};

/** One kind's outstanding receipt, whether a send is in flight, its retry timer and whether it is dead. */
export type Channel = {
    receipt: Receipt | null;
    /** When the hall last acknowledged this kind, so a storm inside its recording window is not resent. */
    settledAt: number;
    sending: boolean;
    terminal: boolean;
    timer: number | undefined;
};

/** How many times one receipt may be put on the wire, whatever the outcome of each attempt was. */
export const maxSends = 4;

const pattern = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/i;

/**
 * `exam.page_hidden` keeps the key the hall wrote before other observations existed, so a receipt an earlier
 * visit to this sitting left behind is still drained. Every later kind gets a key of its own.
 */
function receiptKey(attempt: string, signal: IntegritySignal): string {
    if (signal === 'exam.page_hidden') {
        return `exam-visibility:${attempt}`;
    }

    return `exam-visibility:${attempt}:${signal}`;
}

function read(attempt: string, signal: IntegritySignal): Receipt | null {
    try {
        const value = JSON.parse(sessionStorage.getItem(receiptKey(attempt, signal)) ?? 'null');
        if (
            typeof value?.id === 'string' &&
            pattern.test(value.id) &&
            Number.isInteger(value.sends) &&
            value.sends >= 0 &&
            value.sends <= maxSends
        ) {
            return value;
        }
    } catch {
        /* Storage is optional. */
    }

    return null;
}

function write(attempt: string, signal: IntegritySignal, value: Receipt | null): void {
    try {
        if (value) {
            sessionStorage.setItem(receiptKey(attempt, signal), JSON.stringify(value));
            return;
        }

        sessionStorage.removeItem(receiptKey(attempt, signal));
    } catch {
        /* In-memory delivery still works. */
    }
}

export type ChannelStore = {
    of: (signal: IntegritySignal) => Channel;
    remember: (signal: IntegritySignal, value: Receipt | null) => void;
    end: (signal: IntegritySignal) => void;
    close: () => void;
    cancel: () => void;
};

export function openChannels(attempt: string): ChannelStore {
    const channels = new Map<IntegritySignal, Channel>();

    const of = (signal: IntegritySignal): Channel => {
        const known = channels.get(signal);
        if (known) {
            return known;
        }

        const created: Channel = {
            receipt: read(attempt, signal),
            settledAt: 0,
            sending: false,
            terminal: false,
            timer: undefined,
        };
        channels.set(signal, created);

        return created;
    };

    return {
        of,
        remember: (signal, value) => {
            of(signal).receipt = value;
            write(attempt, signal, value);
        },
        end: (signal) => {
            const channel = of(signal);
            window.clearTimeout(channel.timer);
            channel.timer = undefined;
            channel.terminal = true;
        },
        close: () => {
            for (const [signal, channel] of channels.entries()) {
                window.clearTimeout(channel.timer);
                channel.timer = undefined;
                channel.terminal = true;
                write(attempt, signal, null);
            }
        },
        cancel: () => {
            for (const channel of channels.values()) {
                window.clearTimeout(channel.timer);
                channel.timer = undefined;
            }
        },
    };
}
