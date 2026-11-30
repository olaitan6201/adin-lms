import { useRef, useState, type ChangeEvent, type DragEvent } from 'react';
import { Icon } from '@/components/icons/Icon';

type Props = {
    accept?: string;
    chosen: string;
    hint: string;
    onFile: (file: File | null) => void;
};

/**
 * The prototype dropzone box, made real: a dropped file is written into the same keyboard-reachable
 * file input the form submits, so there is one selection and one value to post.
 */
export function DropTarget({ accept, chosen, hint, onFile }: Props) {
    const input = useRef<HTMLInputElement>(null);
    const [dragging, setDragging] = useState(false);

    function choose(event: ChangeEvent<HTMLInputElement>) {
        onFile(event.target.files?.[0] ?? null);
    }

    function allowDrag(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(true);
    }

    function takeDrop(event: DragEvent<HTMLDivElement>) {
        event.preventDefault();
        setDragging(false);

        const file = event.dataTransfer.files[0];
        if (file === undefined || input.current === null) {
            return;
        }

        const transfer = new DataTransfer();
        transfer.items.add(file);
        input.current.files = transfer.files;
        onFile(file);
    }

    return (
        <div
            className={`rounded-xl border-2 border-dashed px-6 py-6 text-center transition-colors ${
                dragging ? 'border-brand-400 bg-brand-50/40' : 'border-ink-200 bg-ink-50/50'
            }`}
            onDragEnter={allowDrag}
            onDragOver={allowDrag}
            onDragLeave={() => setDragging(false)}
            onDrop={takeDrop}
        >
            <span className="mx-auto flex size-9 items-center justify-center rounded-xl bg-white text-ink-500 shadow-sm">
                <Icon name="upload" className="size-5" />
            </span>
            <p className="mt-2 text-sm font-medium text-ink-700">Drop files to upload</p>
            <p className="mt-0.5 text-xs text-ink-400">{hint}</p>
            <label className="mt-3 block text-left">
                <span className="label">Material file</span>
                <input
                    accept={accept}
                    aria-describedby="material-file-state"
                    className="input block w-full"
                    name="file"
                    ref={input}
                    type="file"
                    onChange={choose}
                />
                <span id="material-file-state" className="text-xs text-ink-500">
                    {chosen === ''
                        ? 'Drop a file above or choose one here; the type is checked before it leaves this page.'
                        : `Selected: ${chosen}`}
                </span>
            </label>
        </div>
    );
}
