import { Head, Link } from '@inertiajs/react';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Tabs } from '@/components/ui/navigation/Tabs';
import { Action } from '@/components/ui/controls/Action';
import BrandingPanel from '@/components/operations/BrandingPanel';
import { AccessibilityTab } from '@/components/operations/administration/AccessibilityTab';
import { BackupRecoveryTab } from '@/components/operations/administration/BackupRecoveryTab';
import { ConnectionPointsCard, PortabilityCard } from '@/components/operations/administration/ConnectionPointsCard';
import { DataProtectionTab } from '@/components/operations/administration/DataProtectionTab';
import { InstallableAppCard } from '@/components/operations/administration/InstallableAppCard';
import { PlatformPolicyCard } from '@/components/operations/administration/PlatformPolicyCard';
import { AuditTrailCard, SecurityEventsCard } from '@/components/operations/administration/SecurityAuditPanels';
import type { DeskProps } from '@/components/operations/administration/deskTypes';

export default function Administration({
    settings,
    integrations,
    security,
    audit,
    infrastructure,
    backup,
    privacy,
    routes,
}: DeskProps) {
    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="Administration" />
            <PageHeader
                eyebrow="System"
                title="Administration"
                description="Settings, integrations, security, recovery, data protection and the portability paths the institution has agreed."
                actions={
                    <>
                        <a
                            className="btn btn-outline"
                            href={routes.auditExport}
                            download
                        >
                            Audit export
                        </a>
                        <Action
                            href={routes.operationsHome}
                            icon="activity"
                            variant="primary"
                        >
                            System health
                        </Action>
                    </>
                }
            />
            <Tabs
                label="Administration sections"
                items={[
                    {
                        id: 'settings',
                        label: 'Settings',
                        content: (
                            <div className="space-y-5">
                                <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-2">
                                    <BrandingPanel />
                                    <PlatformPolicyCard
                                        settings={settings}
                                        routes={routes}
                                    />
                                </div>
                                <InstallableAppCard />
                            </div>
                        ),
                    },
                    {
                        id: 'integrations',
                        label: 'Integrations',
                        count: integrations.connections.length,
                        content: (
                            <div className="space-y-5">
                                <ConnectionPointsCard
                                    connections={integrations.connections}
                                    routes={routes}
                                />
                                <PortabilityCard formats={integrations.portability} />
                            </div>
                        ),
                    },
                    {
                        id: 'security',
                        label: 'Security and audit',
                        content: (
                            <div className="space-y-5">
                                <SecurityEventsCard
                                    security={security}
                                    routes={routes}
                                />
                                <AuditTrailCard
                                    audit={audit}
                                    routes={routes}
                                />
                            </div>
                        ),
                    },
                    {
                        id: 'backup',
                        label: 'Backup and recovery',
                        content: (
                            <BackupRecoveryTab
                                infrastructure={infrastructure}
                                backup={backup}
                                routes={routes}
                            />
                        ),
                    },
                    {
                        id: 'privacy',
                        label: 'Data protection',
                        content: (
                            <DataProtectionTab
                                privacy={privacy}
                                settings={settings}
                                routes={routes}
                            />
                        ),
                    },
                    {
                        id: 'accessibility',
                        label: 'Accessibility',
                        content: <AccessibilityTab />,
                    },
                ]}
            />
            <p className="text-[12.5px] text-ink-500">
                Identity, retention, monitoring and backup evidence are saved by the operations endpoints and stay
                governed by the operations and privacy permissions; revoked sessions are handled in the{' '}
                <Link
                    className="underline"
                    href={routes.sessions}
                >
                    session monitor
                </Link>
                .
            </p>
        </main>
    );
}
