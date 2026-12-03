import { router } from '@inertiajs/react';
import type { Desk } from '@/components/registry/Desk';
import type { ContentResourceDetail, ContentRevision } from '@/types/registry/content';

export function openRestoreDialog(
    desk: Desk,
    detail: ContentResourceDetail,
    revision: ContentRevision,
) {
    const target = revision.restore;
    if (target === null) {
        return;
    }

    desk.show({
        title: `Restore v${revision.revision}?`,
        subtitle: `${detail.title} · ${detail.lesson}`,
        confirm: true,
        submit: 'Restore version',
        message: `Version ${revision.revision} restored`,
        body: (
            <p className="text-[13px] text-ink-600">
                {`This adds a new revision copying v${revision.revision}. Earlier revisions stay in the history.`}
            </p>
        ),
        save: () => router.post(target, {}, { preserveScroll: true }),
    });
}
