import { Head, Link } from '@inertiajs/react';
import {
    DeliveryLinkDetails,
    deliveryDetailHeadingId,
    deliveryListHeadingId,
    type DeliveryCandidate,
    type SelectedOffering,
} from '@/components/academics/DeliveryLinkDetails';
import type { Choice } from '@/components/academics/RecordForm';
import { RegistryPagination } from '@/components/academics/RegistryPagination';
import { RegistryPanel, RegistryTable } from '@/components/academics/RegistryPanel';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { status } from '@/components/registry/Records';
import { focusAfterRegistryNavigation } from '@/components/academics/registryFocus';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type Props = {
    offerings: (Choice & { url: string })[];
    candidates: DeliveryCandidate[];
    selected: SelectedOffering | null;
    previous: string | null;
    next: string | null;
    listUrl: string;
};

export default function DeliveryLinks({ offerings, candidates, selected, previous, next, listUrl }: Props) {
    return (
        <main className="registry-desk registry-detail min-w-0 space-y-5">
            <Head title={selected ? 'Review offering — Delivery links' : 'Delivery links'} />
            <PageHeader
                eyebrow="Course delivery"
                title="Delivery links"
                description="Confirm which approved course revision a published school offering actually teaches."
            />
            {selected && (
                <DeliveryLinkDetails
                    key={selected.id}
                    offering={selected}
                    candidates={candidates}
                    listUrl={listUrl}
                />
            )}
            <RegistryPanel title="Published offerings" headingId={deliveryListHeadingId}>
                {offerings.length === 0 ? (
                    <EmptyState
                        title={previous ? 'No published offerings on this page.' : 'No published school offerings yet.'}
                    />
                ) : (
                    <RegistryTable title="Published offerings" columns={['Published offering', '']}>
                        {offerings.map(offering => {
                            const current = selected?.id === offering.id;

                            return (
                                <tr key={offering.id}>
                                    <th scope="row" className="px-4 py-3 text-left font-normal">
                                        <Link
                                            id={`delivery-row-${offering.id}`}
                                            href={offering.url}
                                            aria-current={current ? 'page' : undefined}
                                            className="link min-w-0 wrap-anywhere"
                                            onSuccess={() => focusAfterRegistryNavigation(deliveryDetailHeadingId)}
                                        >
                                            {offering.name}
                                        </Link>
                                    </th>
                                    <td>{current && status('Selected', 'emerald')}</td>
                                </tr>
                            );
                        })}
                    </RegistryTable>
                )}
                <RegistryPagination
                    label="Published offering pages"
                    item="offerings"
                    previous={previous}
                    next={next}
                    headingId={deliveryListHeadingId}
                />
            </RegistryPanel>
        </main>
    );
}
