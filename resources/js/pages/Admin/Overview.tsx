import { Head } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { Badge } from '@/components/ui/data-display/Badge';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { Section } from '@/components/overview/AdminOverviewSection';
import { Approvals, RecentActivity, ServiceHealth } from '@/components/overview/AdminOverviewRecords';
import { ExamReadiness } from '@/components/overview/ExamReadiness';
import { AreaChart, DeliveryColumns } from '@/components/overview/Charts';
import { Columns, Tiles } from '@/components/overview/OverviewParts';
import { PercentageBars } from '@/components/overview/PercentageBars';
import type { AdminOverviewData } from '@/types/insights/adminOverview';

const PROTOTYPE_NOTE = 'Prototype data is illustrative. Counts, names and dates are fabricated for '
    + 'design review and do not describe institutional records.';

export default function Overview({ overview }: { overview: AdminOverviewData }) {
    const { links, enrolment, delivery, service, participation } = overview;

    return (
        <main>
            <Head title="Institution overview" />
            <PageHeader
                eyebrow="Institution"
                title="Institution overview"
                description={overview.description}
                actions={
                    <>
                        {links.reports && <Action icon="download" href={links.reports}>Export report</Action>}
                        {links.offerings && (
                            <Action icon="plus" variant="primary" href={links.offerings}>
                                New course offering
                            </Action>
                        )}
                    </>
                }
            />
            <div className="space-y-5">
                <Tiles items={overview.tiles} />
                <Columns
                    left={
                        <Section
                            title="Enrolment over the session"
                            subtitle={enrolment.subtitle}
                            actions={<>
                                <Badge tone="emerald">{enrolment.session}</Badge>
                                {links.structure && (
                                    <Action
                                        icon="external"
                                        variant="ghost"
                                        size="sm"
                                        href={links.structure}
                                    >
                                        Academic structure
                                    </Action>
                                )}
                            </>}
                        >
                            <AreaChart
                                labels={enrolment.labels}
                                periods={enrolment.periods}
                                values={enrolment.values}
                                color="#10B981"
                                height={250}
                                label="Registered students by month"
                                unit="registered students"
                            />
                        </Section>
                    }
                    right={<ServiceHealth service={service} />}
                />
                <Columns
                    left={<Approvals approvals={overview.approvals} />}
                    right={<ExamReadiness {...overview.examinations} />}
                />
                <Columns
                    seven
                    left={
                        <Section
                            title="Course delivery activity"
                            subtitle={delivery.subtitle}
                            actions={<Badge tone="emerald">{delivery.live} live</Badge>}
                        >
                            <DeliveryColumns
                                labels={delivery.labels}
                                periods={delivery.periods}
                                values={delivery.values}
                                unit="active course offerings"
                            />
                        </Section>
                    }
                    right={
                        <Section title="Completion by faculty" subtitle={participation.summary}>
                            <div className="space-y-4">
                                <PercentageBars items={participation.metrics} />
                                {participation.note && (
                                    <div className="rounded-xl border border-ink-100 p-3.5">
                                        <p className="text-[12px] font-semibold text-ink-700">Weakest coverage</p>
                                        <p className="mt-1 text-xs leading-relaxed text-ink-500">{participation.note}</p>
                                    </div>
                                )}
                            </div>
                        </Section>
                    }
                />
                <RecentActivity activity={overview.activity} />
                <Note tone="sky">{PROTOTYPE_NOTE}</Note>
            </div>
        </main>
    );
}
