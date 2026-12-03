import { router } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type { ContentModule } from '@/types/registry/content';
import { ManuscriptForm } from './ManuscriptForm';

export function openManuscript(desk: Desk, modules: ContentModule[]) {
    desk.show({
        title: 'Chapter manuscript',
        subtitle: 'Author the chapter text for a module in this offering',
        submit: 'Save manuscript',
        message: 'Chapter manuscript saved',
        body: <ManuscriptForm modules={modules} />,
        save: (data) => saveManuscript(modules, data),
    });
}

function saveManuscript(modules: ContentModule[], data: FormData): string | void {
    const id = String(data.get('lesson') ?? '');
    const module = modules.find((candidate) => candidate.id === id);

    if (module === undefined) {
        return 'Choose a module to author.';
    }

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
