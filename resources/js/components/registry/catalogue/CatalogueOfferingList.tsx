import { DeskPagination } from '@/components/registry/DeskPagination';
import { Progress, Records, status } from '@/components/registry/Records';
import { ActionMenu, type ActionItem } from '@/components/ui/controls/ActionMenu';
import type { CatalogueChoices, CatalogueOffering } from '@/types/registry/catalogue';
import {
    activeFacets,
    modeLabels,
    stateLabels,
    stateTones,
    type DeliveryPagination,
    type DeliveryRegisterFilters,
    type DeliveryState,
} from '@/types/registry/delivery';
import { OfferingFilters } from '@/components/registry/delivery/OfferingFilters';
/** Props the desk reloads for one register page, which leaves the pipeline counts alone. */
const pageProps = ['offerings', 'total', 'state', 'pagination'];

const facts = [
    'Course',
    'Term',
    'Mode',
    'Instructors',
    'Students',
    'Completion',
    'State',
];

type Props = {
    offerings: CatalogueOffering[];
    pagination: DeliveryPagination;
    total: number;
    state: DeliveryState | null;
    filters: DeliveryRegisterFilters;
    choices: CatalogueChoices;
    lecturers: string | null;
    pageUrl: string;
};

/**
 * The catalogue table. It lists the same offering facts the delivery desk reads and nothing else: the
 * only row control opens a desk the viewer is entitled to, so a reader without the delivery write sees
 * a plain register rather than a menu of destinations that would answer 403.
 */
export function CatalogueOfferingList({
    offerings,
    pagination,
    total,
    state,
    filters,
    choices,
    lecturers,
    pageUrl,
}: Props) {
    const { previous, next } = pagination;
    const narrowed = activeFacets(filters) > 0 || state !== null;
    const opens = offerings.some(
        (record) => record.overview !== undefined || record.content !== undefined || record.classroom !== undefined,
    );

    return (
        <Records
            tableClass="[&_th:last-child]:w-[120px] [&_td:last-child]:text-right"
            keyboardScroll
            title="Course offerings"
            subtitle="Registered offerings, read from the same authorised rows the delivery desks serve"
            rowKeys={offerings.map((record) => record.id)}
            empty={narrowed
                ? 'No offering matches this narrowing. Clear the filters, or widen the pipeline state.'
                : 'No course offering has been registered for this institution yet.'}
            actions={status(`${total} offerings`, 'emerald')}
            columns={opens ? [...facts, ''] : facts}
            rows={offerings.map((record) => row(record, opens))}
            footer={(previous || next) && (
                <DeskPagination
                    window={pagination}
                    previous={previous}
                    next={next}
                    total={total}
                    item="offerings"
                    only={pageProps}
                />
            )}
        >
            <OfferingFilters
                filters={filters}
                choices={choices}
                state={state}
                offering={null}
                action={pageUrl}
                lecturers={lecturers}
                clearHref={pageUrl}
            />
        </Records>
    );
}

/** @returns one row of cells, the trailing one being the destination menu when the viewer holds any. */
function row(record: CatalogueOffering, opens: boolean) {
    const cells = [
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
        record.mode
            ? status(modeLabels[record.mode] ?? record.mode)
            : <span key="mode" className="text-[12px] text-ink-400">-</span>,
        <span key="instructors" className="text-[13px] text-ink-600">
            {record.instructors.join(', ') || 'Unassigned'}
        </span>,
        <span key="students" className="text-[13px] tnum">
            {record.students}
        </span>,
        record.completion === null
            ? <span key="completion" className="text-[12px] text-ink-400">-</span>
            : <Progress key="completion" n={record.completion} />,
        status(stateLabels[record.state], stateTones[record.state]),
    ];

    return opens ? [...cells, <RowLinks key="links" record={record} />] : cells;
}

/** Row destinations, taken only from the links the page service left on the row. */
function RowLinks({ record }: { record: CatalogueOffering }) {
    const items: ActionItem[] = [];

    if (record.overview) {
        items.push({ label: 'Course overview', icon: 'graduation', href: record.overview });
    }

    if (record.content) {
        items.push({ label: 'Content library', icon: 'document', href: record.content });
    }

    if (record.classroom) {
        items.push({ label: 'Live classroom', icon: 'video', href: record.classroom });
    }

    return <ActionMenu items={items} />;
}
