import { useRef, type ChangeEvent } from 'react';
import { ImagePlus, Loader2 } from 'lucide-react';
import { figureTypes } from './uploadFigure';

type Props = {
    onPick: (file: File) => void;
    busy: boolean;
    disabled: boolean;
};

/**
 * The toolbar action that attaches a picture to a rich text.
 *
 * The picker is deliberately un-named: it is a way to choose a file, not a field of the form, and the
 * picture travels on its own so the editor can show the server's refusal before anything is saved.
 */
export function FigureButton({ onPick, busy, disabled }: Props) {
    const picker = useRef<HTMLInputElement>(null);

    function open() {
        picker.current?.click();
    }

    function choose(event: ChangeEvent<HTMLInputElement>) {
        const file = event.target.files?.[0];

        event.target.value = '';

        if (file) {
            onPick(file);
        }
    }

    return (
        <>
            <button
                type="button"
                className="rich-text-tool"
                aria-label="Insert picture"
                aria-busy={busy}
                title="Insert picture (PNG, JPEG or WebP up to 2 MB)"
                disabled={disabled || busy}
                onClick={open}
            >
                {busy ? (
                    <Loader2
                        size={15}
                        strokeWidth={2}
                        className="animate-spin"
                        aria-hidden
                    />
                ) : (
                    <ImagePlus size={15} strokeWidth={2} aria-hidden />
                )}
            </button>
            <input
                ref={picker}
                type="file"
                accept={figureTypes.join(',')}
                className="hidden"
                tabIndex={-1}
                onChange={choose}
            />
        </>
    );
}
