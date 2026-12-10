import { Head } from '@inertiajs/react';
import { CatalogueRegister } from '@/components/registry/catalogue/CatalogueRegister';
import type { CatalogueData } from '@/types/registry/catalogue';

export default function AdminCourses(props: CatalogueData) {
    return (
        <>
            <Head title="Course catalogue" />
            <CatalogueRegister {...props} />
        </>
    );
}
