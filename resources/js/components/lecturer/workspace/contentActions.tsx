import type { Desk } from '@/components/registry/Desk';
import { contentDialogs } from '@/components/registry/content/contentDialogs';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import type { ContentModule } from '@/types/registry/content';
import type {
    WorkspaceContentDefaults,
    WorkspaceLinks,
    WorkspaceModuleRow,
    WorkspaceResourceRow,
} from '@/types/lecturer/workspace';

/**
 * Workspace editors: add/edit modules, write chapter manuscripts and manage resources, all through
 * the shared content dialogs so the lecturer posts to the lecturer routes carried on each row.
 */
export function contentActions(
    desk: Desk,
    links: WorkspaceLinks,
    defaults: WorkspaceContentDefaults,
    modules: WorkspaceModuleRow[],
) {
    const dialogs = contentDialogs({ desk, routes: { addLesson: links.addLesson }, defaults });

    async function load(url: string): Promise<ContentModule | null> {
        try {
            const response = await fetch(url, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                throw new Error('unavailable');
            }

            return (await response.json()) as ContentModule;
        } catch {
            desk.notify('That module could not be opened.');

            return null;
        }
    }

    async function edit(row: WorkspaceModuleRow) {
        const module = await load(row.edit);
        if (module !== null) {
            dialogs.openLesson(module);
        }
    }

    async function openChapter(row: WorkspaceModuleRow) {
        const module = await load(row.edit);
        if (module !== null) {
            dialogs.openManuscript(module);
        }
    }

    function chooseChapter() {
        desk.show({
            title: 'Write chapter',
            subtitle: 'Pick the module whose manuscript you want to edit',
            body:
                modules.length === 0 ? (
                    <EmptyState
                        icon="document"
                        title="No modules yet"
                        description="Add a module before writing its chapter manuscript."
                    />
                ) : (
                    <ul className="divide-y divide-ink-100">
                        {modules.map((row) => (
                            <li key={row.id} className="flex items-center justify-between gap-3 py-3">
                                <span className="min-w-0 truncate text-[13px] text-ink-700">
                                    {`Week ${row.order} · ${row.title}`}
                                </span>
                                <Action
                                    size="sm"
                                    onClick={() => {
                                        desk.close();
                                        void openChapter(row);
                                    }}
                                >
                                    Open manuscript
                                </Action>
                            </li>
                        ))}
                    </ul>
                ),
        });
    }

    return {
        add: () => dialogs.openLesson(null),
        edit,
        chapter: chooseChapter,
        upload: () => dialogs.openResourceAttach(null, modules),
        manage: (row: WorkspaceResourceRow) => void dialogs.openVersions(row),
    };
}
