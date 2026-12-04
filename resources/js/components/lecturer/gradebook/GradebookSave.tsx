import { useState } from 'react';
import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';

type Props = {
    save: string;
    /** The card repeats the header action, at the smaller control size. */
    compact?: boolean;
};

/** Saves the score sheet: complete entries move into moderation for the HOD to approve. */
export function GradebookSave({ save, compact = false }: Props) {
    const [saving, setSaving] = useState(false);

    function saveSheet() {
        router.post(
            save,
            {},
            {
                preserveScroll: true,
                onStart: () => {
                    setSaving(true);
                },
                onFinish: () => {
                    setSaving(false);
                },
            },
        );
    }

    return (
        <Action
            icon="check"
            variant="primary"
            size={compact ? 'sm' : undefined}
            disabled={saving}
            onClick={saveSheet}
        >
            {saving ? 'Saving…' : 'Publish results'}
        </Action>
    );
}
