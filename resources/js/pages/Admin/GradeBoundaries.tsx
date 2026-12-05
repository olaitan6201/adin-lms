import { Head } from '@inertiajs/react';
import {
    GradeBoundariesPanel,
    type GradeBandRow,
    type GradeBoundaryRow,
    type GradeBoundarySession,
    type GradeCohortRow,
} from '@/components/assessments/admin/GradeBoundariesPanel';
import { PageHeader } from '@/components/ui/layout/PageHeader';

type Props = {
    sessions: GradeBoundarySession[];
    selected: string | null;
    cohorts: GradeCohortRow[];
    selectedCohort: { id: string; code: string; label: string } | null;
    boundaries: GradeBoundaryRow[];
    bands: GradeBandRow[];
    version: number | null;
    scope: 'set' | 'cohort';
    endpoint: string;
    receipt: string | null;
};

export default function GradeBoundaries(props: Props) {
    return (
        <>
            <Head title="Grade boundaries" />
            <PageHeader
                eyebrow="Assessment"
                title="Grade boundaries"
                description="The A–F scale each admission set is graded on. The examination officer sets a set's cutoffs once; every entry cohort inside it inherits them, and a cohort is only given its own scale when it is deliberately graded differently. Gradebooks activated for a set pin the version in force."
            />
            <main className="min-w-0 space-y-5">
                <GradeBoundariesPanel {...props} />
            </main>
        </>
    );
}
