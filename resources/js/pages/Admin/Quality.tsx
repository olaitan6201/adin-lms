import { Head, router } from '@inertiajs/react';
import { useEffect, useRef, useState } from 'react';
import { Action } from '@/components/ui/controls/Action';
import { Icon } from '@/components/icons/Icon';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import { CatalogueEvidence, type CatalogueVersion } from '@/components/academics/quality/CatalogueEvidence';
import { ChecksPanel } from '@/components/academics/quality/ChecksPanel';
import { ComplianceRunPanel } from '@/components/academics/quality/ComplianceRunPanel';
import { FindingsPanel } from '@/components/academics/quality/FindingsPanel';
import { HeaderAction } from '@/components/academics/quality/HeaderAction';
import { ReviewQueuePanel } from '@/components/academics/quality/ReviewQueuePanel';
import type { DeskActions, DeskCheck, DeskFinding, DeskQueueItem, DeskRun, DeskSummary } from '@/components/academics/quality/deskTypes';

type Props = {
    approvedCount: number;
    reviewedCount: number;
    catalogueHref: string;
    evidence: (CatalogueVersion & {
        mapped: number;
        outcomes: number;
    })[];
    run: DeskRun | null;
    summary: DeskSummary;
    checks: DeskCheck[];
    findings: DeskFinding[];
    queue: DeskQueueItem[];
    actions: DeskActions;
    flash: string | null;
};

export default function Quality({
    approvedCount,
    reviewedCount,
    catalogueHref,
    evidence,
    run,
    summary,
    checks,
    findings,
    queue,
    actions,
    flash,
}: Props) {
    const [busy, setBusy] = useState(false);
    const flashRef = useRef<HTMLParagraphElement>(null);

    useEffect(() => {
        if (!flash) {
            return;
        }

        flashRef.current?.focus();
    }, [flash]);

    function runChecksAgain() {
        setBusy(true);

        router.post(actions.run, {}, {
            preserveScroll: true,
            onFinish: () => setBusy(false),
        });
    }

    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="QA and compliance" />
            <PageHeader
                eyebrow="Quality assurance"
                title="QA and compliance"
                description="The checks the institution runs against its own catalogue, and the findings that still need a decision."
                actions={
                    <>
                        <Action
                            disabled={busy}
                            icon="refresh"
                            onClick={runChecksAgain}
                            variant="outline"
                        >
                            {busy ? 'Running checks' : 'Run checks again'}
                        </Action>
                        <HeaderAction
                            href={actions.structure}
                            icon="target"
                            label="Report approved structure"
                            reason="This account cannot open the academic core desk."
                            variant="outline"
                        />
                        <HeaderAction
                            download
                            href={run === null ? null : actions.export}
                            icon="download"
                            label="Export report"
                            reason="Run the checks before exporting a report."
                            variant="primary"
                        />
                    </>
                }
            />
            {flash && (
                <p
                    ref={flashRef}
                    className="rounded-xl border border-brand-200 bg-brand-50/70 px-3.5 py-3 text-[13px] leading-relaxed text-brand-900"
                    role="status"
                    tabIndex={-1}
                >
                    {flash}
                </p>
            )}
            <Note tone="sky">
                A reviewer sees the approved catalogue, the running checks and the open findings.
                A reviewer cannot publish, grade or release a result.
            </Note>
            <ComplianceRunPanel
                busy={busy}
                onRun={runChecksAgain}
                summary={summary}
            />
            <ChecksPanel
                checks={checks}
                exportHref={run === null ? null : actions.export}
            />
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <FindingsPanel findings={findings} />
                <ReviewQueuePanel
                    items={queue}
                    reviewHref={actions.structure}
                />
            </div>
            <CatalogueEvidence
                approvedCount={approvedCount}
                catalogueHref={catalogueHref}
                evidence={evidence}
                reviewedCount={reviewedCount}
            />
            <div className="flex items-center gap-2 text-[12px] text-ink-400">
                <Icon
                    aria-hidden
                    className="h-4 w-4"
                    name="history"
                />
                <span>Every check run, finding, decision and export is written to the audit log with the reviewer as the actor.</span>
            </div>
        </main>
    );
}
