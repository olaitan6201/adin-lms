import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { Link } from '@inertiajs/react';
import type { DeskRoutes, DeskSettings } from './deskTypes';

type PolicyRow = {
    term: string;
    value: string;
    description: string;
    badge?: { label: string; tone: string };
    href?: string;
    hrefLabel?: string;
};

function uploadLabel(bytes: number): string {
    if (bytes <= 0) {
        return 'No server upload limit is published';
    }

    return `${(bytes / 1048576).toFixed(0)} MB per upload`;
}

export function PlatformPolicyCard({ settings, routes }: { settings: DeskSettings; routes: DeskRoutes }) {
    const rows: PolicyRow[] = [
        {
            term: 'Require multi-factor authentication for privileged roles',
            value: settings.mfaRequiredForOperator ? 'Enforced' : 'Not required for your role',
            description: 'Every account holding a staff or officer role must verify with their configured factor: an authenticator app or an emailed code.',
            badge: { label: settings.mfaRequiredForOperator ? 'On your session' : 'Student or guardian path', tone: settings.mfaRequiredForOperator ? 'emerald' : 'slate' },
        },
        {
            term: 'Idle session logout',
            value: `After ${settings.idleMinutes} minutes`,
            description: 'Ends an inactive session after the configured period.',
        },
        {
            term: 'Allow guardian access',
            value: `${settings.guardianApprovals} active approval${settings.guardianApprovals === 1 ? '' : 's'}`,
            description: 'Guardians see only progress explicitly approved by staff.',
            href: routes.guardianApprovals,
            hrefLabel: 'Review guardian approvals',
        },
        {
            term: 'Notification channels',
            value: settings.deliveryChannels.length ? settings.deliveryChannels.join(', ') : 'None',
            description: 'Email is the only connected transport in this build; push and SMS are stored preferences that wait for a gateway.',
        },
        {
            term: 'Record consent for personal data processing',
            value: `${settings.consentGrants} granted · ${settings.consentWithdrawn} withdrawn`,
            description: `Notice ${settings.consentNotice} (${settings.consentPurpose}); required where the NDPA 2023 applies to the record.`,
            href: routes.consentDesk,
            hrefLabel: 'Open the consent desk',
        },
        {
            term: 'Upload limit',
            value: uploadLabel(settings.uploadLimitBytes),
            description: 'Published by the application server; the content and exchange desks validate below it.',
        },
        {
            term: 'System name',
            value: settings.systemName,
            description: 'Set by deployment; the institution name shown across the interface is editable in Institution identity.',
        },
    ];

    return (
        <RegistryPanel
            title="Platform policy"
            subtitle="Defaults that apply to every account, read from the running configuration"
        >
            <dl className="divide-y divide-ink-100">
                {rows.map((row) => (
                    <div
                        className="flex flex-wrap items-start justify-between gap-x-6 gap-y-1 py-3 first:pt-0 last:pb-0"
                        key={row.term}
                    >
                        <div className="min-w-0 flex-1">
                            <dt className="text-[13px] font-semibold text-ink-800">{row.term}</dt>
                            <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">{row.description}</p>
                        </div>
                        <dd className="min-w-0 text-right">
                            <p className="text-[13px] font-semibold text-ink-900">{row.value}</p>
                            {row.badge && (
                                <p className="mt-1">
                                    <Badge tone={row.badge.tone}>{row.badge.label}</Badge>
                                </p>
                            )}
                            {row.href && (
                                <p className="mt-1">
                                    <Link
                                        className="text-[12.5px] underline"
                                        href={row.href}
                                    >
                                        {row.hrefLabel}
                                    </Link>
                                </p>
                            )}
                        </dd>
                    </div>
                ))}
            </dl>
            <Note tone="sky">
                Changing these values means editing the deployment: session lifetime and the upload limit live in the
                server environment, and a per-row platform-policy store is not part of this build. Institution name
                and logo are the editable identity fields beside this panel.
            </Note>
        </RegistryPanel>
    );
}
