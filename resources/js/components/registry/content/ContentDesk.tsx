import { useState } from 'react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import type { ContentDeskData, ContentModule } from '@/types/registry/content';
import { contentDialogs } from './contentDialogs';
import { contentTabs, readContentQuery, writeContentQuery, type ContentTab } from './contentQuery';
import { ModuleTable } from './ModuleTable';
import { ResourceFilters } from './ResourceFilters';
import { ResourceTable } from './ResourceTable';
import { ChecklistPanel } from './ChecklistPanel';
import { UploadRejectionsPanel } from './UploadRejectionsPanel';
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
    const [tab, setTab] = useState<ContentTab>(() => readContentQuery().tab);
    const [moduleFilter, setModuleFilter] = useState(() => readContentQuery().module);
    const [accessFilter, setAccessFilter] = useState(() => readContentQuery().access);
    const [query, setQuery] = useState(() => readContentQuery().q);
    const dialogs = contentDialogs({ desk, routes, defaults });
    const limitMib = uploads.payload?.sizeLimitMib ?? null;
    const needle = query.trim().toLowerCase();
    const narrowed = needle !== '' || moduleFilter !== '' || accessFilter !== '';

    const shown = resources.filter(
        (resource) =>
            (needle === '' || `${resource.title} ${resource.lesson}`.toLowerCase().includes(needle)) &&
            (moduleFilter === '' || resource.module === moduleFilter) &&
            (accessFilter === '' || resource.state === accessFilter),
    );

    function remember(next: { tab: ContentTab; q: string; module: string; access: string }) {
        writeContentQuery(next);
    }

    function addLesson() {
        dialogs.openLesson(null);
    }

    function attachResource(module: ContentModule) {
        dialogs.openResourceAttach(module);
    }

    function selectTab(index: number) {
        const next = contentTabs[index] ?? 'modules';
        setTab(next);
        remember({ tab: next, q: query, module: moduleFilter, access: accessFilter });
    }

    function viewResources(module: ContentModule) {
        setQuery('');
        setModuleFilter(module.id);
        setAccessFilter('');
        setTab('resources');
        remember({ tab: 'resources', q: '', module: module.id, access: '' });
    }

    function chooseQuery(value: string) {
        setQuery(value);
        remember({ tab, q: value, module: moduleFilter, access: accessFilter });
    }

    function chooseModule(value: string) {
        setModuleFilter(value);
        remember({ tab, q: query, module: value, access: accessFilter });
    }

    function chooseAccess(value: string) {
        setAccessFilter(value);
        remember({ tab, q: query, module: moduleFilter, access: value });
    }

    function clearFilters() {
        setQuery('');
        setModuleFilter('');
        setAccessFilter('');
        remember({ tab, q: '', module: '', access: '' });
    }

    return (
        <Register
            eyebrow="Content"
            title="Content library"
            description="Weekly modules, chapter manuscripts and the resources attached to them, with versioning and access control."
            tabs={[['Modules'], ['Resource register'], ['Authoring checklist']]}
            active={contentTabs.indexOf(tab)}
            select={selectTab}
            actions={
                <Action icon="chart" href={routes.report}>
                    Content report
                </Action>
            }
            overlay={desk.overlay}
        >
            {tab === 'modules' && (
                <ModuleTable
                    reference={offering.reference}
                    modules={modules}
                    onAdd={addLesson}
                    onEdit={dialogs.openLesson}
                    onUpload={attachResource}
                    onManuscript={dialogs.openManuscript}
                    onViewResources={viewResources}
                />
            )}
            {tab === 'resources' && (
                <>
                    <ResourceTable
                        resources={shown}
                        limitMib={limitMib}
                        onOpen={dialogs.openVersions}
                        empty={narrowed ? 'No resource matches these filters.' : undefined}
                        lead={
                            <ResourceFilters
                                modules={modules}
                                query={query}
                                module={moduleFilter}
                                access={accessFilter}
                                onQuery={chooseQuery}
                                onModule={chooseModule}
                                onAccess={chooseAccess}
                                onClear={clearFilters}
                            />
                        }
                    />
                    <UploadRejectionsPanel state={uploads} />
                </>
            )}
            {tab === 'checklist' && <ChecklistPanel checks={checks} />}
            <Note tone="sky">
                Resource access can be scheduled by week and restricted by delivery mode. Replacing a file keeps the previous
                version available for audit and for students who downloaded it.
            </Note>
        </Register>
    );
}
