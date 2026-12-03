import { router } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type { ContentModule } from '@/types/registry/content';
import { ManuscriptForm } from './ManuscriptForm';

export function openManuscript(desk: Desk, module: ContentModule) {
    desk.show({
        title: 'Chapter manuscript',
        subtitle: `Week ${module.order} · ${module.title}`,
        submit: 'Save manuscript',
        message: 'Chapter manuscript saved',
        body: <ManuscriptForm module={module} />,
        save: (data) => saveManuscript(module, data),
    });
}

function saveManuscript(module: ContentModule, data: FormData): void {
    router.post(module.update, payload(module, String(data.get('body') ?? '')), {
        preserveScroll: true,
    });
}

function payload(module: ContentModule, body: string): Record<string, string> {
    const fields: Record<string, string> = {
        title: module.title,
        kind: module.kind,
        published: module.published ? '1' : '0',
        position: String(module.order),
        body,
    };

    if (module.opensAt !== null) {
        fields.opens_at = module.opensAt;
    }

    if (module.closesAt !== null) {
        fields.closes_at = module.closesAt;
    }

    return fields;
}
