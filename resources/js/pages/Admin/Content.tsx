import { Head } from '@inertiajs/react';
import { ContentDesk } from '@/components/registry/content/ContentDesk';
import { useUploadAllowList } from '@/components/registry/content/uploadAllowList';
import type { ContentDeskData } from '@/types/registry/content';

export default function AdminContent(props: ContentDeskData) {
    const uploads = useUploadAllowList(props.routes.allowList);

    return (
        <>
            <Head title="Content library" />
            <ContentDesk {...props} uploads={uploads} />
        </>
    );
}
