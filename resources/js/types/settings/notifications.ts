export type Cadence = 'immediate' | 'daily' | 'weekly';

export type ChannelChoice = {
    id: string;
    label: string;
    /** The value saved on the account, whether or not the portal can deliver on it. */
    enabled: boolean;
    /** Server-owned: false when no delivery transport is registered for the channel. */
    available: boolean;
    /** Copy that names the missing transport; null while the channel delivers. */
    notice: string | null;
};

export type CategoryPreference = {
    id: string;
    label: string;
    description: string;
    cadence: Cadence;
    digest: string;
    channels: ChannelChoice[];
    produced: boolean;
};

export type QuietSwitch = {
    key: string;
    label: string;
    description: string;
    checked: boolean;
};

export type QuietHours = {
    enabled: boolean;
    from: string;
    to: string;
    switches: QuietSwitch[];
};

export type DeviceState = 'current_session' | 'signed_in';

export type DeviceRow = {
    id: string;
    reference: string;
    device: string;
    state: DeviceState;
    lastActivity: string;
    validUntil: string;
};

export type NotificationDesk = {
    context: 'admin' | 'guardian';
    email: string;
    saved: boolean;
    flash: string | null;
    categories: CategoryPreference[];
    quietHours: QuietHours;
    devices: DeviceRow[];
    canSignOutDevices: boolean;
    sessionsUrl: string | null;
    actions: {
        save: string;
        test: string;
        devices: string;
    };
};

export type PreferenceDraft = {
    categories: Record<string, { cadence: Cadence; channels: Record<string, boolean> }>;
    quiet_hours: Record<string, boolean>;
};

export const deviceStateLabel: Record<DeviceState, string> = {
    current_session: 'Current session',
    signed_in: 'Signed in',
};

export const cadenceOptions: readonly Cadence[] = ['immediate', 'daily', 'weekly'];

export function draftOf(desk: Pick<NotificationDesk, 'categories' | 'quietHours'>): PreferenceDraft {
    const categories: PreferenceDraft['categories'] = {};
    for (const category of desk.categories) {
        const channels: Record<string, boolean> = {};
        for (const channel of category.channels) {
            channels[channel.id] = channel.enabled;
        }

        categories[category.id] = { cadence: category.cadence, channels };
    }

    const quietHours: Record<string, boolean> = {};
    for (const row of desk.quietHours.switches) {
        quietHours[row.key] = row.checked;
    }

    return { categories, quiet_hours: quietHours };
}
