import { router } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type {
    ContentDefaults,
    ContentModule,
    ContentResourceDetail,
} from '@/types/registry/content';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import { AccessForm } from './AccessForm';
import { DeskSelect } from './Fields';
import { LessonForm } from './LessonForm';
import { openManuscript } from './manuscriptDialog';
import { ResourceForm } from './ResourceForm';
import { openRestoreDialog } from './restoreDialog';

const lessonFields = ['title', 'body', 'position', 'activity_type', 'duration_minutes', 'published', 'opens_at', 'closes_at', 'expected_revision'];
const accessFields = ['download_allowed', 'opens_at', 'closes_at'];

type ModuleChoice = Pick<ContentModule, 'id' | 'order' | 'title' | 'materials'>;

function named(data: FormData, fields: string[]): Record<string, string> {
    const payload: Record<string, string> = {};

    for (const field of fields) {
        const value = String(data.get(field) ?? '').trim();
        if (value !== '') {
            payload[field] = value;
        }
    }

    return payload;
}

type Dialogs = {
    desk: Desk;
    routes: { addLesson: string };
    defaults: ContentDefaults;
};

/** The content desk editors: each keeps its unsaved inputs in the dialog and posts to its owner's route. */
export function contentDialogs({ desk, routes, defaults }: Dialogs) {
    function openLesson(module: ContentModule | null) {
        const target = module ? module.update : routes.addLesson;

        desk.show({
            title: module ? `Week ${module.order} · ${module.title}` : 'Add module',
            subtitle: module ? `${module.items} learning items · ${module.state}` : `Next week ${defaults.position}`,
            submit: 'Save module',
            message: 'Module saved',
            body: <LessonForm module={module} defaults={defaults} />,
            save: (data) => {
                const payload: Record<string, string | null> = named(data, lessonFields);
                if (!String(data.get('activity_type') ?? '').trim()) {
                    payload.activity_type = null;
                }

                if (!String(data.get('duration_minutes') ?? '').trim()) {
                    payload.duration_minutes = null;
                }

                router.post(target, payload, { preserveScroll: true });
            },
        });
    }

    function openResourceAttach(module: ContentModule | null, choices: ModuleChoice[] = []) {
        if (module === null && choices.length === 0) {
            desk.show({
                title: 'Upload resource',
                subtitle: 'Choose the module this resource belongs to',
                body: (
                    <EmptyState
                        icon="document"
                        title="No modules yet"
                        description="Add a module before attaching a resource to it."
                    />
                ),
            });

            return;
        }

        const fallback = choices.map((choice) => ({
            value: choice.id,
            label: `Week ${choice.order} · ${choice.title}`,
        }));

        desk.show({
            title: 'Upload resource',
            subtitle: module ? `Week ${module.order} · ${module.title}` : 'Choose the module this resource belongs to',
            submit: 'Save resource',
            message: 'Resource added',
            body: (
                <>
                    {module === null && (
                        <DeskSelect
                            name="module_id"
                            label="Module"
                            value=""
                            options={fallback}
                        />
                    )}
                    <ResourceForm />
                </>
            ),
            save: (data) => {
                const target = module ?? choices.find((choice) => choice.id === data.get('module_id'));
                if (!target) {
                    return 'Choose the module this resource belongs to.';
                }

                router.post(target.materials, data, { preserveScroll: true });
            },
        });
    }

    async function openVersions(resource: { detail: string }) {
        try {
            const response = await fetch(resource.detail, {
                headers: { Accept: 'application/json' },
                credentials: 'same-origin',
            });
            if (!response.ok) {
                desk.notify('This resource could not be opened.');

                return;
            }

            showVersions((await response.json()) as ContentResourceDetail);
        } catch {
            desk.notify('This resource could not be opened.');
        }
    }

    function showVersions(detail: ContentResourceDetail) {
        desk.show({
            title: detail.title,
            subtitle: `${detail.type} · ${detail.lesson}`,
            submit: 'Save access',
            message: 'Resource access updated',
            body: (
                <AccessForm
                    detail={detail}
                    onNewVersion={() => openNewVersion(detail)}
                    onRestore={(revision) => openRestoreDialog(desk, detail, revision)}
                />
            ),
            save: (data) => router.patch(detail.update, named(data, accessFields), { preserveScroll: true }),
        });
    }

    function openNewVersion(detail: ContentResourceDetail) {
        const target = detail.revision;
        if (target === null) {
            return;
        }

        desk.show({
            title: `New version · ${detail.title}`,
            subtitle: `${detail.type} · ${detail.lesson}`,
            submit: 'Upload version',
            message: 'Version uploaded',
            body: (
                <ResourceForm
                    title={detail.title}
                    body={detail.current?.body ?? ''}
                    externalUrl={detail.current?.externalUrl ?? ''}
                    downloadAllowed={detail.access.downloadAllowed ? '1' : '0'}
                    opensAt={detail.access.opensAt}
                    closesAt={detail.access.closesAt}
                />
            ),
            save: (data) => router.post(target, data, { preserveScroll: true }),
        });
    }

    return {
        openLesson,
        openResourceAttach,
        openVersions,
        openManuscript: (module: ContentModule) => openManuscript(desk, module),
    };
}
