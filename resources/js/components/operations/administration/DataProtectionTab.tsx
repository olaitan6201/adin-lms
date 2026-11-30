import RetentionPolicy from '@/components/operations/privacy/RetentionPolicy';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { Link } from '@inertiajs/react';
import type { DeskRoutes, DeskSettings, PrivacyContext } from './deskTypes';

export function DataProtectionTab({
    privacy,
    settings,
    routes,
}: {
    privacy: PrivacyContext;
    settings: DeskSettings;
    routes: DeskRoutes;
}) {
    const retentionLabel =
        privacy.retentionDays === null ? 'Disabled until configured' : `Withdrawn ${privacy.retentionDays} days`;

    return (
        <div className="space-y-5">
            <RegistryPanel
                title="Data protection and retention"
                subtitle="Personal data is restricted, stored securely, and deleted or archived on schedule"
                actions={
                    <Badge tone={privacy.openCases > 0 ? 'amber' : 'emerald'}>
                        {privacy.openCases} open of {privacy.totalCases} cases
                    </Badge>
                }
            >
                <ul className="divide-y divide-ink-100">
                    <li className="py-3 first:pt-0">
                        <p className="text-[13px] font-semibold text-ink-800">
                            <Link
                                className="underline"
                                href={routes.privacyDesk}
                            >
                                Privacy case register
                            </Link>
                        </p>
                        <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">
                            Subject access, breach, retention hold and records-disposition cases advance one recorded
                            stage at a time. {privacy.openCases === 0 ? 'No case is open.' : `${privacy.openCases} case(s) await action.`}
                        </p>
                    </li>
                    <li className="py-3">
                        <p className="text-[13px] font-semibold text-ink-800">
                            <Link
                                className="underline"
                                href={routes.consentDesk}
                            >
                                Feedback consent (notice {settings.consentNotice})
                            </Link>
                        </p>
                        <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">
                            Guardian and employer data is captured with a consent reference. The register holds{' '}
                            {settings.consentGrants} granted and {settings.consentWithdrawn} withdrawn records.
                        </p>
                    </li>
                    <li className="py-3">
                        <p className="text-[13px] font-semibold text-ink-800">Legally required exports</p>
                        <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">
                            An authorised officer exports or extracts a subject record through the case register; every
                            run needs a second-person approval and leaves an audit receipt.
                        </p>
                    </li>
                    <li className="py-3 last:pb-0">
                        <p className="text-[13px] font-semibold text-ink-800">Breach notification workflow</p>
                        <p className="mt-0.5 text-[12.5px] leading-relaxed text-ink-500">
                            Record, contain, decide and follow up: each breach case stage is its own audit event, so a
                            referred incident is traceable without a separate tracker.
                        </p>
                    </li>
                </ul>
                <Note tone="sky">
                    Education is treated as a designated major-importance sector for data protection purposes. The
                    data protection officer reports to the institutional register.
                </Note>
            </RegistryPanel>
            <div className="grid items-start gap-5 lg:grid-cols-2">
                <RetentionPolicy days={privacy.retentionDays} />
                <RegistryPanel
                    title="Retention schedule"
                    subtitle="Only configured schedules are listed; unlisted data sets have no deletion authority in this build"
                >
                    <RegistryTable
                        title="Retention schedule"
                        columns={['Data set', 'Retention', 'Basis']}
                    >
                        <tr>
                            <th
                                scope="row"
                                className="border-t border-ink-100 px-4 py-3 text-left align-middle font-normal text-ink-700"
                            >
                                <span className="font-medium text-ink-800">Withdrawn feedback consent records</span>
                            </th>
                            <td className="border-t border-ink-100 px-4 py-3 text-[13px] text-ink-600">{retentionLabel}</td>
                            <td className="border-t border-ink-100 px-4 py-3 text-[13px] text-ink-500">
                                Consent under the NDPA 2023; deletion still needs an approved privacy case.
                            </td>
                        </tr>
                    </RegistryTable>
                </RegistryPanel>
            </div>
        </div>
    );
}
