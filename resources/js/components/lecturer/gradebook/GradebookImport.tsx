import { useRef, useState, type ChangeEvent } from 'react';
import { router } from '@inertiajs/react';
import { Action } from '@/components/ui/controls/Action';
import { toast } from '@/components/ui/feedback/Toaster';

/**
 * Uploads the score sheet the lecturer downloaded back into the desk. The server decides whether the
 * file is this course's current sheet; a refusal is raised as the standard popup notification and the
 * accepted marks reload the sheet with the flash receipt.
 */
export function GradebookImport({ url }: { url: string | null }) {
    const picker = useRef<HTMLInputElement>(null);
    const [busy, setBusy] = useState(false);

    function choose() {
        picker.current?.click();
    }

    function upload(file: File | null) {
        if (file === null || url === null) {
            return;
        }

        router.post(
            url,
            { sheet: file },
            {
                forceFormData: true,
                preserveScroll: true,
                only: ['sheet', 'policy', 'history', 'release', 'flash'],
                onStart: () => {
                    setBusy(true);
                },
                onFinish: () => {
                    setBusy(false);
                },
                onError: (errors) => {
                    toast(errors.sheet ?? 'The score sheet could not be imported.', 'rose');
                },
            },
        );
    }

    function selected(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0] ?? null;
        event.target.value = '';
        upload(file);
    }

    if (url === null) {
        return null;
    }

    return (
        <>
            <input
                ref={picker}
                type="file"
                accept=".csv,text/csv"
                className="sr-only"
                aria-label="Score sheet file"
                onChange={selected}
            />
            <Action
                size="sm"
                icon="upload"
                onClick={choose}
                aria-busy={busy}
            >
                {busy ? 'Importing…' : 'Import sheet'}
            </Action>
        </>
    );
}
