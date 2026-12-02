import { useState } from 'react';
import { Records, Progress, status } from '@/components/registry/Records';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { ActionMenu, type ActionItem } from '@/components/ui/controls/ActionMenu';
import { OfferingFilters } from './OfferingFilters';
import type { PublicationAction } from './OfferingPublication';
import type { IntakeChoices, IntakeRoutes } from './intakeTypes';
import {
    activeFacets,
    modeLabels,
    stateLabels,
    stateTones,
    type DeliveryPagination,
    type DeliveryOffering,
    type DeliveryRegisterFilters,
    type DeliveryState,
} from '@/types/registry/delivery';

/** Props the desk reloads for one register page, which leaves the roster and intake panels alone. */
const pageProps = ['offerings', 'total', 'state', 'pagination'];

export function OfferingList({
    offerings,
    pagination,
    total,
    state,
    filters,
    choices,
    routes,
    offering,
    manage,
    decide,
    showRoster,
    intake,
    importFeed,
    exportUrl,
}: {
    offerings: DeliveryOffering[];
    pagination: DeliveryPagination;
    total: number;
    state: DeliveryState | null;
    filters: DeliveryRegisterFilters;
    choices: IntakeChoices;
    routes: IntakeRoutes;
    offering: string | null;
    manage: (offering: DeliveryOffering) => void;
    decide: (offering: DeliveryOffering, action: PublicationAction) => void;
    showRoster: (offering: DeliveryOffering) => void;
    intake: () => void;
    importFeed: () => void;
    exportUrl: string;
}) {
    const [pending, setPending] = useState(false);
    const start = () => setPending(true);
    const finish = () => setPending(false);
    const { previous, next } = pagination;
    const narrowed = activeFacets(filters) > 0 || state !== null;

    /** The register the table is showing, so the download covers every page of the same narrowing. */
    const cardActions: ActionItem[] = [
        { label: 'Export register', icon: 'download', href: exportUrl, download: true },
        { label: 'Import roster', icon: 'upload', onSelect: importFeed },
        { label: 'New offering', icon: 'plus', onSelect: intake },
    ];

    /** Publication entries come from the server links, so the menu never offers a refused transition. */
    function rowActions(record: DeliveryOffering): ActionItem[] {
        const items: ActionItem[] = [
            { label: 'Manage', icon: 'edit', onSelect: () => manage(record) },
            { label: 'Roster', icon: 'users', onSelect: () => showRoster(record) },
        ];

        if (record.publish !== null) {
            items.push({ label: 'Publish', icon: 'check', onSelect: () => decide(record, 'publish') });
        }

        if (record.unpublish !== null) {
            items.push({ label: 'Unpublish', icon: 'close', danger: true, onSelect: () => decide(record, 'unpublish') });
        }

        return items;
    }

    return (
        <Records
            tableClass="[&_th:last-child]:w-[120px] [&_td:last-child]:text-right"
            title="Course offerings"
            subtitle="Approved structure, assigned instructors, consumed roster and publication state"
            rowKeys={offerings.map((record) => record.id)}
            empty={narrowed
                ? 'No offering matches this narrowing. Clear the filters, or widen the pipeline state.'
                : 'No course offering has been registered yet.'}
            actions={
                <>
                    {status(`${total} offerings`, 'emerald')}
                    <ActionMenu items={cardActions} />
                </>
            }
            columns={['Course', 'Term', 'Mode', 'Instructors', 'Students', 'Completion', 'State', '']}
            rows={offerings.map((record) => [
                <div key="offering" className="min-w-0">
                    <p className="truncate font-medium text-ink-800">
                        {record.title ?? 'Offering without curriculum entry'}
                    </p>
                    <p className="truncate font-mono text-[11px] text-ink-400">
                        {record.code ?? record.external ?? 'No course record'}
                    </p>
                </div>,
                <span key="term" className="text-[13px] text-ink-600">
                    {record.term ?? 'No term set'}
                </span>,
                record.mode ? status(modeLabels[record.mode] ?? record.mode) : <span className="text-[12px] text-ink-400">-</span>,
                <span key="instructors" className="text-[13px] text-ink-600">
                    {record.instructors.join(', ') || 'Unassigned'}
                </span>,
                <span key="students" className="text-[13px] tnum">
                    {record.students}
                </span>,
                record.completion === null ? (
                    <span key="completion" className="text-[12px] text-ink-400">-</span>
                ) : (
                    <Progress key="completion" n={record.completion} />
                ),
                status(stateLabels[record.state], stateTones[record.state]),
                <ActionMenu key="actions" items={rowActions(record)} />,
            ])}
            footer={(previous || next) && (
                <Pagination>
                    <PaginationContent>
                        {previous && (
                            <PaginationItem>
                                <PaginationPrevious
                                    href={previous}
                                    only={pageProps}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                />
                            </PaginationItem>
                        )}
                        {next && (
                            <PaginationItem>
                                <PaginationNext
                                    href={next}
                                    only={pageProps}
                                    preserveScroll
                                    preserveState
                                    onStart={start}
                                    onFinish={finish}
                                />
                            </PaginationItem>
                        )}
                                {pending && <li role="status">Loading page…</li>}
                    </PaginationContent>
                </Pagination>
            )}
        >
            <OfferingFilters
                filters={filters}
                choices={choices}
                state={state}
                offering={offering}
                action={routes.page}
                lecturers={routes.lecturers}
                clearHref={routes.page}
            />
        </Records>
    );
}
