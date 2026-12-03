import { router } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type {
    ContentDefaults,
    ContentModule,
    ContentResource,
    ContentResourceDetail,
    ContentRoutes,
} from '@/types/registry/content';
import { AccessForm } from './AccessForm';
import { LessonForm } from './LessonForm';
import { ResourceForm } from './ResourceForm';

const lessonFields = ['title', 'kind', 'body', 'position', 'published', 'opens_at', 'closes_at'];
const accessFields = ['download_allowed', 'opens_at', 'closes_at'];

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
    routes: ContentRoutes;
    modules: ContentModule[];
    defaults: ContentDefaults;
};

/** The content desk editors: each keeps its unsaved inputs in the dialog and posts to its owner's route. */
export function contentDialogs({ desk, routes, modules, defaults }: Dialogs) {
    function openLesson(module: ContentModule | null, initialKind = 'weekly') {
        const target = module ? module.update : routes.addLesson;
        const manuscript = module === null && initialKind === 'chapter';

        desk.show({
            title: module ? `Week ${module.order} · ${module.title}` : manuscript ? 'Add chapter manuscript' : 'Add module',
            subtitle: module ? `${module.items} learning items · ${module.state}` : `Next week ${defaults.position}`,
            submit: manuscript ? 'Save manuscript' : 'Save module',
            message: manuscript ? 'Chapter manuscript saved' : 'Module saved',
            body: <LessonForm module={module} defaults={defaults} initialKind={initialKind} />,
            save: (data) => router.post(target, named(data, lessonFields), { preserveScroll: true }),
        });
    }

    function openResourceAttach(module: ContentModule | null) {
        desk.show({
            title: 'Upload resource',
            subtitle: module ? module.title : 'Choose the module to attach to',
            submit: 'Save resource',
            message: 'Resource added',
            body: <ResourceForm lessonHref={routes.lessons} lesson={module} />,
            save: (data) => storeResource(data),
        });
    }

    function storeResource(data: FormData): string | void {
        const lesson = String(data.get('lesson') ?? '').trim();
        const target = modules.find((module) => module.id === lesson);

        if (target === undefined) {
            return 'Choose a lesson in this offering to attach the resource to.';
        }

        router.post(target.materials, data, { preserveScroll: true });
    }

    async function openVersions(resource: ContentResource) {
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
            body: <AccessForm detail={detail} />,
            save: (data) => router.patch(detail.update, named(data, accessFields), { preserveScroll: true }),
        });
    }

    return { openLesson, openResourceAttach, openVersions };
}
