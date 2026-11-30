import { useState, type FormEvent } from 'react';
import { router } from '@inertiajs/react';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import type { ContentModule } from '@/types/registry/content';
import { DeskSelect, DeskText } from './Fields';
import { DropTarget } from './DropTarget';
import { checkRefusal, dropAccept, dropHint, serverMessage } from './uploadRules';
import type { UploadAllowListState } from './uploadAllowList';

const downloads = [
    { value: '1', label: 'Allow download' },
    { value: '0', label: 'View only in the reader' },
];

/** A real upload affordance for one lesson material, checked against the allow-list before it is sent. */
export function MaterialDropzone({
    lessons,
    lessonHref,
    state,
}: {
    lessons: ContentModule[];
    lessonHref: string | null;
    state: UploadAllowListState;
}) {
    const [chosen, setChosen] = useState('');
    const [refusal, setRefusal] = useState('');
    const [busy, setBusy] = useState(false);
    const ready = lessonHref !== null && lessons.length > 0;

    function inspect(file: File | null) {
        setChosen(file?.name ?? '');
        setRefusal(file === null ? '' : checkRefusal(file, state.payload));
    }

    function store(lesson: ContentModule, data: FormData, form: HTMLFormElement) {
        setBusy(true);
        setRefusal('');
        router.post(lesson.materials, data, {
            preserveScroll: true,
            onError: (bag) => setRefusal(serverMessage(bag)),
            onSuccess: () => {
                form.reset();
                setChosen('');
            },
            onFinish: () => setBusy(false),
        });
    }

    function upload(event: FormEvent<HTMLFormElement>) {
        event.preventDefault();

        const form = event.currentTarget;
        const data = new FormData(form);
        const lesson = lessons.find((row) => row.id === data.get('lesson'));
        const file = data.get('file');

        if (lesson === undefined) {
            setRefusal('Choose the lesson this material belongs to — the desk stores a file against one lesson.');

            return;
        }

        if (!(file instanceof File) || file.size === 0) {
            setRefusal('Choose a file to attach. A link or written text is added with Attach resource.');

            return;
        }

        const reason = checkRefusal(file, state.payload);
        if (reason !== '') {
            setRefusal(reason);

            return;
        }

        store(lesson, data, form);
    }

    return (
        <form
            className="space-y-3"
            onSubmit={upload}
        >
            <DropTarget
                accept={dropAccept(state.payload)}
                chosen={chosen}
                hint={dropHint(state.payload, state.failed)}
                onFile={inspect}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                {lessonHref !== null && (
                    <SearchableSelect
                        href={lessonHref}
                        name="lesson"
                        label="Attach to lesson"
                        hint="Search the lessons in this offering."
                        required
                    />
                )}
                <DeskText
                    name="title"
                    label="Resource title"
                    required
                />
            </div>
            <DeskSelect
                name="download_allowed"
                label="Download"
                value="1"
                options={downloads}
            />
            {refusal !== '' && (
                <p
                    className="rounded-lg border border-rose-200 bg-rose-50 px-3 py-2 text-[13px] text-rose-800"
                    role="alert"
                >
                    {refusal}
                </p>
            )}
            <div className="flex flex-wrap items-center justify-end gap-2">
                <span className="text-[12px] text-ink-500">
                    {!ready
                        ? 'Add a lesson to this offering before uploading a file.'
                        : refusal === ''
                            ? 'The file is sent only after its type passes the allow-list.'
                            : 'Clear the reason above before the file is sent.'}
                </span>
                <button
                    className="btn btn-primary"
                    type="submit"
                    disabled={!ready || busy}
                >
                    {busy ? 'Uploading…' : 'Upload material'}
                </button>
            </div>
        </form>
    );
}
