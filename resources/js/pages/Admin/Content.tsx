import { Head } from '@inertiajs/react';
import { ContentDesk } from '@/components/registry/content/ContentDesk';
import type { ContentDeskData } from '@/types/registry/content';

export default function AdminContent(props: ContentDeskData) {
    return (
        <>
            <Head title="Content library" />
            <ContentDesk {...props} />
        </>
    );
}
