import { useState } from 'react';
import { Head } from '@inertiajs/react';
import { LiveHierarchy } from '@/components/registry/structure/LiveHierarchy';
import { StructureEditor } from '@/components/registry/structure/StructureEditor';
import { StructureHealthSummary } from '@/components/registry/structure/StructureHealthSummary';
import { StructureProgrammes } from '@/components/registry/structure/StructureProgrammes';
import { StructureSessions } from '@/components/registry/structure/StructureSessions';
import type { Selection, StructureProps } from '@/components/registry/structure/liveRecords';
import { toast, Toaster } from '@/components/ui/feedback/Toaster';
import { Note } from '@/components/ui/feedback/Note';
import { PageHeader } from '@/components/ui/layout/PageHeader';

export default function LiveStructure(props: StructureProps) {
    const [selection, select] = useState<Selection | null>(null);

    function open(next: Selection) {
        select(next);
    }

    function close() {
        select(null);
    }

    function saved() {
        close();
        toast('Structure record saved.');
    }

    return (
        <main className="min-w-0">
            <Head title="Academic structure" />
            <PageHeader
                eyebrow="Academic organisation"
                title="Academic structure"
                description="The hierarchy that oversight, roster scope and reporting resolve through: every faculty, department and programme sits inside it."
            />
            <div className="space-y-5">
                <div className="grid items-start gap-5 xl:grid-cols-[2fr_1fr]">
                    <LiveHierarchy records={props} />
                    <StructureHealthSummary records={props} />
                </div>
                <StructureProgrammes records={props} />
                <StructureSessions records={props} edit={open} saved={saved} />
                <Note>
                    Oversight scopes are inherited: a dean sees every department in the faculty,
                    a head of department sees only their own department.
                </Note>
            </div>
            <Toaster />
            {selection && (
                <StructureEditor
                    selection={selection}
                    structure={props}
                    close={close}
                    saved={saved}
                />
            )}
        </main>
    );
}
