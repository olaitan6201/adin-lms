import { Progress, Records, status } from '@/components/registry/Records';
import { Action } from '@/components/ui/controls/Action';
import { releaseLabels, releaseTones, type ContentModule } from '@/types/registry/content';

export function ModuleTable({
    modules,
    onAdd,
    onEdit,
    onAddResource,
}: {
    modules: ContentModule[];
    onAdd: () => void;
    onEdit: (module: ContentModule) => void;
    onAddResource: (module: ContentModule) => void;
}) {
    return (
        <Records
            tableClass="[&_th:last-child]:w-[170px] [&_td:last-child]:text-right"
            title="Weekly lessons"
            subtitle={`${modules.length} lessons authored for this offering`}
            rowKeys={modules.map((module) => module.id)}
            actions={
                <Action
                    size="sm"
                    icon="plus"
                    onClick={onAdd}
                >
                    Add lesson
                </Action>
            }
            columns={['Order', 'Lesson', 'Kind', 'Items', 'Learner progress', 'State', '']}
            rows={modules.map((module) => [
                <span key="order" className="font-mono text-[11.5px] text-ink-500">
                    {module.order}
                </span>,
                <span key="title" className="font-medium text-ink-800">
                    {module.title}
                </span>,
                <span key="kind" className="text-[13px] text-ink-600">
                    {module.kind}
                </span>,
                <span key="items" className="tnum text-[13px]">
                    {module.items}
                </span>,
                <Progress key="progress" n={module.completion} />,
                status(releaseLabels[module.state] ?? module.state, releaseTones[module.state]),
                <div key="actions" className="flex justify-end gap-1.5">
                    <Action size="sm" onClick={() => onEdit(module)}>
                        Edit
                    </Action>
                    <Action size="sm" icon="upload" onClick={() => onAddResource(module)}>
                        Resource
                    </Action>
                </div>,
            ])}
        />
    );
}
