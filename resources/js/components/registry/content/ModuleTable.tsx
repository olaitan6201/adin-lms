import { Progress, Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { ActionMenu, type ActionItem } from '@/components/ui/controls/ActionMenu';
import { releaseLabels, releaseTones, type ContentModule } from '@/types/registry/content';

export function ModuleTable({
    reference,
    modules,
    onAdd,
    onEdit,
    onUpload,
    onManuscript,
    onViewResources,
}: {
    reference: string;
    modules: ContentModule[];
    onAdd: () => void;
    onEdit: (module: ContentModule) => void;
    onUpload: (module: ContentModule) => void;
    onManuscript: (module: ContentModule) => void;
    onViewResources: (module: ContentModule) => void;
}) {
    const items = modules.reduce((total, module) => total + module.items, 0);
    const subtitle = `${reference} · ${modules.length} ${modules.length === 1 ? 'module' : 'modules'} · ${items} learning ${items === 1 ? 'item' : 'items'}`;

    function rowActions(module: ContentModule): ActionItem[] {
        return [
            { label: 'View resources', icon: 'library', onSelect: () => onViewResources(module) },
            { label: 'Manuscript', icon: 'document', onSelect: () => onManuscript(module) },
            { label: 'Edit', icon: 'edit', onSelect: () => onEdit(module) },
            { label: 'Upload resource', icon: 'upload', onSelect: () => onUpload(module) },
        ];
    }

    return (
        <Records
            tableClass="[&_th:first-child]:w-[80px] [&_th:last-child]:w-[110px] [&_td:last-child]:text-right"
            title="Weekly modules"
            subtitle={subtitle}
            rowKeys={modules.map((module) => module.id)}
            actions={
                <Action size="sm" icon="plus" onClick={onAdd}>
                    Add module
                </Action>
            }
            columns={['Week', 'Module', 'Items', 'Learner progress', 'State', '']}
            rows={modules.map((module) => [
                <span key="week" className="font-mono text-[11.5px] font-medium text-ink-500">
                    {module.order}
                </span>,
                <span key="title" className="font-medium text-ink-800">
                    {module.title}
                </span>,
                <span key="items" className="tnum text-[13px]">
                    {module.items}
                </span>,
                <Progress key="progress" n={module.completion} />,
                status(releaseLabels[module.state] ?? module.state, releaseTones[module.state]),
                <ActionMenu
                    key="actions"
                    items={rowActions(module)}
                />,
            ])}
        />
    );
}
