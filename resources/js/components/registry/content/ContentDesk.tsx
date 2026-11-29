import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Register, useDesk } from '@/components/registry/Desk';
import { Action } from '@/components/ui/controls/Action';
import { EmptyState } from '@/components/ui/feedback/EmptyState';
import {
    type ContentDeskData,
    type ContentModule,
    type ContentResource,
    type ContentResourceDetail,
} from '@/types/registry/content';
import { OfferingPicker } from './OfferingPicker';
import { OfferingSummary } from './OfferingSummary';
import { ModuleTable } from './ModuleTable';
import { ResourceTable } from './ResourceTable';
import { ChecklistPanel } from './ChecklistPanel';
import { LessonForm } from './LessonForm';
import { ResourceForm } from './ResourceForm';
import { AccessForm } from './AccessForm';

const lessonFields = ['title', 'kind', 'body', 'position', 'published', 'opens_at', 'closes_at'];
const accessFields = ['download_allowed', 'opens_at', 'closes_at'];

export function ContentDesk({ offering, modules, resources, checks, counts, defaults, routes }: ContentDeskData) {
    const desk = useDesk();
    const [tab, setTab] = useState(0);

    function named(data: FormData, fields: string[]) {
        const payload: Record<string, string> = {};

        for (const field of fields) {
            const value = String(data.get(field) ?? '').trim();
            if (value !== '') {
                payload[field] = value;
            }
        }

        return payload;
    }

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

    return (
        <Register
            eyebrow="Content library"
            title="Content library"
            description="Weekly lessons, the resources attached to them and the authoring checklist for one offering, read from the live content pipeline."
            tabs={[['Lessons', counts.lessons], ['Resources', counts.resources], ['Checklist', checks.length]]}
            active={tab}
            select={setTab}
            actions={
                offering === null ? (
                    <span className="text-[13px] text-ink-400">No offering selected</span>
                ) : (
                    <>
                        <Action icon="plus" onClick={() => openLesson(null)}>
                            Add lesson
                        </Action>
                        <Action icon="upload" variant="primary" onClick={() => openResourceAttach(null)}>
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
                            onAdd={() => openLesson(null)}
                            onEdit={openLesson}
                            onAddResource={openResourceAttach}
                        />
                    )}
                    {tab === 1 && (
                        <ResourceTable
                            resources={resources}
                            onAdd={() => openResourceAttach(null)}
                            onOpen={openVersions}
                        />
                    )}
                    {tab === 2 && <ChecklistPanel checks={checks} counts={counts} />}
                </>
            )}
        </Register>
    );
}
