import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Table } from '@/components/ui/data-display/Table';
import { Card } from '@/components/ui/layout/Card';
import { deviceStateLabel, type DeviceRow } from '@/types/settings/notifications';

type Props = {
    devices: DeviceRow[];
    canSignOut: boolean;
    sessionsUrl: string | null;
    processing: boolean;
    signOut: () => void;
};

function when(value: string): string {
    return new Date(value).toLocaleString();
}

export function DevicesCard({ devices, canSignOut, sessionsUrl, processing, signOut }: Props) {
    const rows = devices.map((device) => [
        <span className="flex items-center gap-2" key={`${device.id}-device`}>
            <Icon name="monitor" className="h-4 w-4 text-ink-400" />
            <span className="text-[13px] font-medium text-ink-800">{device.device}</span>
            <span className="text-[12px] text-ink-500">{device.reference}</span>
        </span>,
        <time dateTime={device.lastActivity} className="text-[12.5px] text-ink-600" key={`${device.id}-seen`}>
            {when(device.lastActivity)}
        </time>,
        <time dateTime={device.validUntil} className="text-[12.5px] text-ink-600" key={`${device.id}-until`}>
            {when(device.validUntil)}
        </time>,
        <Badge key={`${device.id}-state`} tone={device.state === 'current_session' ? 'emerald' : 'slate'}>
            {deviceStateLabel[device.state]}
        </Badge>,
    ]);

    return (
        <Card
            title="Devices signed in to your account"
            subtitle="Sign out every other device signed in to your account"
            actions={
                canSignOut
                    ? [
                        <Action
                            key="sign-out"
                            variant="outline"
                            size="sm"
                            icon="logout"
                            onClick={signOut}
                            disabled={processing || devices.length < 2}
                        >
                            Sign out other devices
                        </Action>,
                    ]
                    : null
            }
            bodyClassName="p-0"
        >
            <Table
                columns={['Device', 'Last activity', 'Session valid until', 'State']}
                rows={rows}
                rowKeys={devices.map((device) => device.id)}
                empty="No signed-in session was found for this account."
                scrollLabel="Signed-in devices"
            />
            {!canSignOut && sessionsUrl && (
                <p className="border-t border-ink-100 px-5 py-3 text-[12.5px] text-ink-600">
                    Device sign-out is handled by the ICT operations desk.{' '}
                    <Link className="link" href={sessionsUrl}>
                        Open the session register
                    </Link>
                    .
                </p>
            )}
        </Card>
    );
}
