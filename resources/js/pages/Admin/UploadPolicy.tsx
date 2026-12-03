import { Head } from '@inertiajs/react';
import { UploadAllowListPanel } from '@/components/registry/content/UploadAllowListPanel';
import { useUploadAllowList } from '@/components/registry/content/uploadAllowList';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type UploadPolicyData = {
    endpoint: string;
};

export default function UploadPolicy({ endpoint }: UploadPolicyData) {
    const uploads = useUploadAllowList(endpoint);

    return (
        <>
            <Head title="Upload policy" />
            <PageHeader
                eyebrow="Content"
                title="Upload policy"
                description="The institution-wide file types a resource revision may carry, and the validation applied to each before any file reaches private storage."
            />
            <main className="min-w-0 space-y-5">
                <UploadAllowListPanel state={uploads} />
            </main>
        </>
    );
}
