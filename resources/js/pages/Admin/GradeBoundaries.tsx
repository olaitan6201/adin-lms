import { Head } from '@inertiajs/react';
import {
    GradeBoundariesPanel,
    type GradeBandRow,
    type GradeBoundaryRow,
} from '@/components/assessments/admin/GradeBoundariesPanel';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type Props = {
    sets: { id: string; code: string; label: string }[];
    selected: string | null;
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    endpoint: string;
    receipt: string | null;
};

export default function GradeBoundaries({
    sets,
    selected,
    boundaries,
    bands,
    version,
    endpoint,
    receipt,
}: Props) {
    return (
        <>
            <Head title="Grade boundaries" />
            <PageHeader
                eyebrow="Assessment"
                title="Grade boundaries"
                description="The A–F scale each admission set is graded on. The examination officer sets a set's cutoffs once; every gradebook activated for that set pins the version in force, and per-course amendments stay on the gradebook desk."
            />
            <main className="min-w-0 space-y-5">
                <GradeBoundariesPanel
                    sets={sets}
                    selected={selected}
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
