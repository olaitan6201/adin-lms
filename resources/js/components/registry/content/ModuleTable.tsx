import { Progress, Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { releaseLabels, releaseTones, type ContentModule } from '@/types/registry/content';

export function ModuleTable({
    reference,
    modules,
    onAdd,
    onEdit,
    onManuscript,
}: {
    reference: string;
    modules: ContentModule[];
    onAdd: () => void;
    onEdit: (module: ContentModule) => void;
    onManuscript: (module: ContentModule) => void;
}) {
    const items = modules.reduce((total, module) => total + module.items, 0);
    const subtitle = `${reference} · ${modules.length} ${modules.length === 1 ? 'module' : 'modules'} · ${items} learning ${items === 1 ? 'item' : 'items'}`;

    return (
        <Records
            tableClass="[&_th:first-child]:w-[80px] [&_th:last-child]:w-[190px] [&_td:last-child]:text-right"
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
                <>
                    <Action
                        key="manuscript"
                        size="sm"
                        icon="document"
                        onClick={() => onManuscript(module)}
                    >
                        Manuscript
                    </Action>
                    <Action key="edit" size="sm" onClick={() => onEdit(module)}>
                        Edit
                    </Action>
                </>,
            ])}
        />
    );
}
