import { Head } from '@inertiajs/react';
import {
    GradeBoundariesPanel,
    type GradeBandRow,
    type GradeBoundaryRow,
} from '@/components/assessments/admin/GradeBoundariesPanel';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type Props = {
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    endpoint: string;
    receipt: string | null;
};

export default function GradeBoundaries({ boundaries, bands, version, endpoint, receipt }: Props) {
    return (
        <>
            <Head title="Grade boundaries" />
            <PageHeader
                eyebrow="Assessment"
                title="Grade boundaries"
                description="The institution A–F scale applied whenever a gradebook is activated. The examination officer sets each cutoff once; per-course amendments stay on the gradebook desk."
            />
            <main className="min-w-0 space-y-5">
                <GradeBoundariesPanel
                    boundaries={boundaries}
                    bands={bands}
                    version={version}
                    endpoint={endpoint}
                    receipt={receipt}
                />
            </main>
        </>
    );
}
