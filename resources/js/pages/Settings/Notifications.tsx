import { Head, useForm, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { ConfirmDialog } from '@/components/ui/overlays/ConfirmDialog';
import { CategoryRows } from '@/components/settings/notifications/CategoryRows';
import { DevicesCard } from '@/components/settings/notifications/DevicesCard';
import { QuietHoursCard } from '@/components/settings/notifications/QuietHoursCard';
import {
    draftOf,
    type Cadence,
    type NotificationDesk,
    type PreferenceDraft,
} from '@/types/settings/notifications';

export default function Notifications(desk: NotificationDesk) {
    const form = useForm<PreferenceDraft>(draftOf(desk));
    const flashRef = useRef<HTMLParagraphElement>(null);
    const [confirmingSignOut, setConfirmingSignOut] = useState(false);

    useEffect(() => {
        if (!desk.flash) {
            return;
        }

        flashRef.current?.focus();
    }, [desk.flash]);

    function changeChannel(category: string, channel: string, enabled: boolean) {
        form.setData((current) => ({
            ...current,
            categories: {
                ...current.categories,
                [category]: {
                    ...current.categories[category],
                    channels: { ...current.categories[category].channels, [channel]: enabled },
                },
            },
        }));
    }

    function changeCadence(category: string, cadence: Cadence) {
        form.setData((current) => ({
            ...current,
            categories: { ...current.categories, [category]: { ...current.categories[category], cadence } },
        }));
    }

    function changeSwitch(key: string, checked: boolean) {
        form.setData((current) => ({
            ...current,
            quiet_hours: { ...current.quiet_hours, [key]: checked },
        }));
    }

    function preferencesSaved() {
        form.setDefaults();
    }

    function savePreferences() {
        form.put(desk.actions.save, {
            preserveScroll: true,
            onSuccess: preferencesSaved,
        });
    }

    function sendTestNotification() {
        router.post(desk.actions.test, {}, { preserveScroll: true });
    }

    function signOutOtherDevices() {
        router.delete(desk.actions.devices, { preserveScroll: true });
    }

    return (
        <main className="min-w-0 space-y-5">
            <Head title="Notification settings" />
            <PageHeader
                eyebrow="Preferences"
                title="Notification settings"
                description="Choose what reaches you, on which channel, and when you are interrupted."
                actions={
                    <>
                        <Action
                            variant="outline"
                            icon="bell"
                            onClick={sendTestNotification}
                            disabled={form.processing}
                        >
                            Test notification
                        </Action>
                        <Action
                            variant="primary"
                            icon="save"
                            onClick={savePreferences}
                            disabled={form.processing}
                        >
                            Save preferences
                        </Action>
                    </>
                }
            />
            <div className="space-y-5">
                {desk.flash && (
                    <p
                        ref={flashRef}
                        role="status"
                        tabIndex={-1}
                        className="rounded-xl border border-brand-200 bg-brand-50/70 px-3.5 py-3 text-[13px] leading-relaxed text-brand-900"
                    >
                        {desk.flash}
                    </p>
                )}
                <Note>
                    These preferences apply to your own account only. A notice leaves the portal by email today:
                    a channel with no delivery transport configured is shown as unavailable, and choosing one
                    takes effect only once that transport is registered here.
                </Note>
                {desk.context === 'guardian' && (
                    <Note>
                        Class schedule announcements for students who have approved your access use the
                        Announcements category. Saving these preferences with Email on for Announcements opts
                        you in; turn that channel off to opt out.
                    </Note>
                )}
                <CategoryRows
                    categories={desk.categories}
                    draft={form.data.categories}
                    saved={desk.saved}
                    dirty={form.isDirty}
                    processing={form.processing}
                    errors={form.errors}
                    changeChannel={changeChannel}
                    changeCadence={changeCadence}
                    save={savePreferences}
                />
                <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                    <QuietHoursCard
                        quietHours={desk.quietHours}
                        draft={form.data.quiet_hours}
                        changeSwitch={changeSwitch}
                    />
                    <DevicesCard
                        devices={desk.devices}
                        canSignOut={desk.canSignOutDevices}
                        sessionsUrl={desk.sessionsUrl}
                        processing={form.processing}
                        signOut={() => setConfirmingSignOut(true)}
                    />
                </div>
            </div>
            {confirmingSignOut && (
                <ConfirmDialog
                    title="Sign out other devices"
                    message="Every other signed-in session ends now and those devices must sign in again."
                    confirmLabel="Sign out devices"
                    onConfirm={() => {
                        setConfirmingSignOut(false);
                        signOutOtherDevices();
                    }}
                    close={() => setConfirmingSignOut(false)}
                />
            )}
        </main>
    );
}
