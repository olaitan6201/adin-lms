import { type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { Card } from '@/components/ui/layout/Card';
import type { ContentOffering, ContentRoutes } from '@/types/registry/content';

export function OfferingPicker({ routes, offering }: { routes: ContentRoutes; offering: ContentOffering | null }) {
    function load(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();
        const data = new FormData(event.currentTarget);
        const reference = String(data.get('offering') ?? '').trim();

        if (reference === '') {
            return;
        }

        router.get(routes.page, { offering: reference }, { preserveScroll: true });
    }

    return (
        <Card
            title="Content library offering"
            subtitle="Choose an offering to read its real lesson register and resources"
            bodyClassName="flex flex-wrap items-end gap-3"
        >
            <form className="flex w-full flex-wrap items-end gap-3" onSubmit={load}>
                <div className="min-w-64 flex-1">
                    <SearchableSelect
                        href={routes.offerings}
                        name="offering"
                        label="Offering"
                        hint="Search by external reference, course code or title."
                        initialValue={offering?.reference}
                        initialLabel={offering?.title}
                    />
                </div>
                <button className="btn btn-primary" type="submit">
                    Load library
                </button>
            </form>
        </Card>
    );
}
