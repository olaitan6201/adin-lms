import { useState } from 'react';
import { Records, Progress, status } from '@/components/registry/Records';
import {
    Pagination,
    PaginationContent,
    PaginationItem,
    PaginationNext,
    PaginationPrevious,
} from '@/components/ui/pagination';
import { Action } from '@/components/ui/controls/Action';
import { OfferingFilters } from './OfferingFilters';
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
    unpublish,
    intake,
    transfer,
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
    unpublish: (offering: DeliveryOffering) => void;
    intake: () => void;
    transfer: () => void;
}) {
    const [pending, setPending] = useState(false);
    const start = () => setPending(true);
    const finish = () => setPending(false);
    const { previous, next } = pagination;
    const narrowed = activeFacets(filters) > 0 || state !== null;

    return (
        <Records
            tableClass="[&_th:last-child]:w-[150px] [&_td:last-child]:text-right"
            title="Course offerings"
            subtitle="Approved structure, assigned instructors, consumed roster and publication state"
            rowKeys={offerings.map((record) => record.id)}
            empty={narrowed
                ? 'No offering matches this narrowing. Clear the filters, or widen the pipeline state.'
                : 'No course offering has been registered yet.'}
            actions={
                <>
                    {status(`${total} offerings`, 'emerald')}
                    <Action
                        size="sm"
                        icon="upload"
                        onClick={transfer}
                    >
                        Import roster
                    </Action>
                    <Action
                        size="sm"
                        icon="plus"
                        variant="primary"
                        onClick={intake}
                    >
                        New offering
                    </Action>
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
                <div key="actions" className="flex justify-end gap-1.5">
                    <Action size="sm" onClick={() => manage(record)}>
                        Manage
                    </Action>
                    {record.state === 'published' && (
                        <Action size="sm" onClick={() => unpublish(record)}>
                            Unpublish
                        </Action>
                    )}
                </div>,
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
