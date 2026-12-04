import type { Desk } from '@/components/registry/Desk';
import { contentDialogs } from '@/components/registry/content/contentDialogs';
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

    return {
        add: () => dialogs.openLesson(null),
        edit,
        manuscript: (row: WorkspaceModuleRow) => void openChapter(row),
        upload: () => dialogs.openResourceAttach(null, modules),
        manage: (row: WorkspaceResourceRow) => void dialogs.openVersions(row),
    };
}
