import { useState, type ReactNode } from 'react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import type { ContentDeskData, ContentModule } from '@/types/registry/content';
import { contentDialogs } from './contentDialogs';
import { ModuleTable } from './ModuleTable';
import { ResourceTable } from './ResourceTable';
import { ChecklistPanel } from './ChecklistPanel';
import { MaterialDropzone } from './MaterialDropzone';
import { UploadAllowListPanel } from './UploadAllowListPanel';
import type { UploadAllowListState } from './uploadAllowList';

type ContentDeskProps = ContentDeskData & { uploads: UploadAllowListState };

export function ContentDesk({
    offering,
    modules,
    resources,
    checks,
    defaults,
    routes,
    uploads,
}: ContentDeskProps) {
    const desk = useDesk();
    const [tab, setTab] = useState(0);
    const dialogs = contentDialogs({ desk, routes, modules, defaults });
    const limitMib = uploads.payload?.sizeLimitMib ?? null;

    function addLesson() {
        dialogs.openLesson(null);
    }

    function addManuscript() {
        dialogs.openLesson(null, 'chapter');
    }

    function attachResource(module: ContentModule | null = null) {
        dialogs.openResourceAttach(module);
    }

    function resourceTable(lead?: ReactNode) {
        return (
            <ResourceTable
                resources={resources}
                limitMib={limitMib}
                onAdd={() => attachResource()}
                onOpen={dialogs.openVersions}
                lead={lead}
            />
        );
    }

    return (
        <Register
            eyebrow="Content"
            title="Content library"
            description="Weekly modules, chapter manuscripts and the resources attached to them, with versioning and access control."
            tabs={[['Modules and resources'], ['Resource register'], ['Authoring checklist']]}
            active={tab}
            select={setTab}
            actions={
                <>
                    <Action icon="chart" href={routes.report}>
                        Content report
                    </Action>
                    <Action icon="upload" variant="primary" onClick={() => attachResource()}>
                        Upload resource
                    </Action>
                </>
            }
            overlay={desk.overlay}
        >
            {tab === 0 && (
                <>
                    <ModuleTable
                        reference={offering.reference}
                        modules={modules}
                        onAdd={addLesson}
                        onEdit={dialogs.openLesson}
                        onAddManuscript={addManuscript}
                    />
                    {resourceTable()}
                </>
            )}
            {tab === 1 && (
                <>
                    {resourceTable(
                        <MaterialDropzone lessons={modules} lessonHref={routes.lessons} state={uploads} />,
                    )}
                    <UploadAllowListPanel state={uploads} />
                </>
            )}
            {tab === 2 && (
                <>
                    <ChecklistPanel checks={checks} />
                    <UploadAllowListPanel state={uploads} />
                </>
            )}
            <Note tone="sky">
                Resource access can be scheduled by week and restricted by delivery mode. Replacing a file keeps the previous
                version available for audit and for students who downloaded it.
            </Note>
        </Register>
    );
}
