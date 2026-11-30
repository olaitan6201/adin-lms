import { useState } from 'react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { ContentDeskData, ContentModule } from '@/types/registry/content';
import { contentDialogs } from './contentDialogs';
import { OfferingPicker } from './OfferingPicker';
import { OfferingSummary } from './OfferingSummary';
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
    counts,
    defaults,
    routes,
    uploads,
}: ContentDeskProps) {
    const desk = useDesk();
    const [tab, setTab] = useState(0);
    const dialogs = contentDialogs({ desk, routes, modules, defaults });

    function addLesson() {
        dialogs.openLesson(null);
    }

    function attachResource(module: ContentModule | null = null) {
        dialogs.openResourceAttach(module);
    }

    return (
        <Register
            eyebrow="Content library"
            title="Content library"
            description="Weekly lessons, the resources attached to them and the authoring checklist for one offering, read from the live content pipeline."
            tabs={[['Lessons', counts.lessons], ['Resource register', counts.resources], ['Authoring checklist', checks.length]]}
            active={tab}
            select={setTab}
            actions={
                offering === null ? (
                    <span className="text-[13px] text-ink-400">No offering selected</span>
                ) : (
                    <>
                        <Action icon="plus" onClick={addLesson}>
                            Add lesson
                        </Action>
                        <Action icon="upload" variant="primary" onClick={() => attachResource()}>
                            Attach resource
                        </Action>
                    </>
                )
            }
            overlay={desk.overlay}
        >
            <OfferingPicker routes={routes} offering={offering} />
            {offering === null ? (
                <EmptyState
                    title="No offering selected"
                    description="Choose an offering above to read its real lesson register, attached resources and authoring checklist."
                />
            ) : (
                <>
                    <OfferingSummary offering={offering} />
                    {tab === 0 && (
                        <ModuleTable
                            modules={modules}
                            onAdd={addLesson}
                            onEdit={dialogs.openLesson}
                            onAddResource={attachResource}
                        />
                    )}
                    {tab === 1 && (
                        <>
                            <ResourceTable
                                lead={<MaterialDropzone lessons={modules} lessonHref={routes.lessons} state={uploads} />}
                                resources={resources}
                                onAdd={() => attachResource()}
                                onOpen={dialogs.openVersions}
                            />
                            <UploadAllowListPanel state={uploads} />
                        </>
                    )}
                    {tab === 2 && (
                        <>
                            <ChecklistPanel checks={checks} counts={counts} />
                            <UploadAllowListPanel state={uploads} />
                        </>
                    )}
                </>
            )}
        </Register>
    );
}
