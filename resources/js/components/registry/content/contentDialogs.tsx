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
    function openLesson(module: ContentModule | null) {
        const target = module ? module.update : routes.addLesson;
        if (target === null) {
            return;
        }

        desk.show({
            title: module ? 'Edit lesson' : 'Add lesson',
            subtitle: module ? module.title : `Next order ${defaults.position}`,
            submit: 'Save lesson',
            message: 'Lesson saved',
            body: <LessonForm module={module} defaults={defaults} />,
            save: (data) => router.post(target, named(data, lessonFields), { preserveScroll: true }),
        });
    }

    function openResourceAttach(module: ContentModule | null) {
        const lessonHref = routes.lessons;
        if (lessonHref === null) {
            return;
        }

        desk.show({
            title: 'Attach a resource',
            subtitle: module ? module.title : 'Choose the lesson to attach to',
            submit: 'Save resource',
            message: 'Resource added',
            body: <ResourceForm lessonHref={lessonHref} lesson={module} />,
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
