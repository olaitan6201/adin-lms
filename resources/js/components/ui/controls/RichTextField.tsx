import { EditorContent } from '@tiptap/react';
import { useId, useRef, useState, type Ref } from 'react';
import { FieldLabel } from '@/components/ui/field';
import { FigureStatus } from './FigureStatus';
import { RichTextToolbar } from './RichTextToolbar';
import { useFigureUpload } from './useFigureUpload';
import { useGapBlanks } from './useGapBlanks';
import { useRichTextEditor, type RichTextFieldHandle } from './useRichTextEditor';
import type { Figure } from './uploadFigure';

export type { RichTextFieldHandle };

type RichTextFieldProps = {
    name: string;
    label: string;
    value?: string | null;
    hint?: string;
    error?: string;
    required?: boolean;
    placeholder?: string;
    /** The stored column's ceiling; the counter appears as the draft approaches it. */
    maxLength?: number;
    /** Set for a name the user types into: the label reads at field tier instead of group-heading tier. */
    fieldLabel?: boolean;
    /** The desk's figures endpoint. Absent means the editor offers no picture at all. */
    figures?: string;
    /** Set when the question carries blanks; adds the gap tool and numbers them on the way out. */
    gaps?: boolean;
    /** How many accepted answers each blank holds, which is what the blank shows when nothing is set. */
    gapCounts?: number[];
    /** Called with the position of a blank the author selects, which is where its answers are written. */
    onGapSelect?: (position: number) => void;
    /** The question as the editor holds it, before the blanks are renumbered for the wire. */
    onGaps?: (draft: string) => void;
    onChange?: (markdown: string) => void;
    ref?: Ref<RichTextFieldHandle>;
};

/**
 * A long-form writing field for people who do not mark up text: it shows buttons and stores markdown.
 *
 * The field posts itself under `name`, so it belongs in an Inertia form rather than carrying a value up
 * through props. What it posts is the renumbered draft, while the editor keeps the author's own blank
 * letters — see useRichTextEditor. Where the question carries blanks, `gapCounts` shows which of them still
 * need answers and `onGapSelect` says which blank the author pressed.
 */
export function RichTextField({
    name,
    label,
    value,
    hint,
    error,
    required = false,
    fieldLabel = false,
    placeholder = 'Start writing…',
    maxLength,
    figures,
    gaps = false,
    gapCounts,
    onGapSelect,
    onGaps,
    onChange,
    ref,
}: RichTextFieldProps) {
    const labelId = useId();
    const hintId = useId();
    const errorId = `${labelId}-error`;
    const body = useRef<HTMLDivElement>(null);
    const [placement, setPlacement] = useState<string | null>(null);
    const { editor, publish, stored, revision } = useRichTextEditor({
        labelId,
        hintId: hint === undefined ? undefined : hintId,
        required,
        value,
        figures,
        gaps,
        onGaps,
        onChange,
        ref,
    });
    const blanks = useGapBlanks({
        body,
        editor,
        enabled: gaps,
        counts: gapCounts,
        select: onGapSelect,
        revision,
    });

    /** A picture is content like any other, so the cursor has to be somewhere words can sit. */
    function place(uploaded: Figure) {
        if (editor === null) {
            return;
        }

        const placed = editor.chain().focus().setImage({ src: uploaded.src, alt: uploaded.alt }).run();

        if (placed === false) {
            setPlacement('The picture could not be placed at the cursor.');
            return;
        }

        setPlacement(null);
        publish(editor.getMarkdown());
    }

    const figure = useFigureUpload({ endpoint: figures, insert: place });

    function insertGap() {
        editor?.chain().focus().insertGap().run();
    }

    const shown = error ?? figure.error ?? placement ?? undefined;

    return (
        <div>
            {fieldLabel ? (
                <FieldLabel id={labelId} data-required={required ? 'true' : undefined}>
                    {label}
                </FieldLabel>
            ) : (
                <span id={labelId} className="label">
                    {label}
                    {required && (
                        <span aria-hidden="true" className="ml-1 text-rose-600">
                            *
                        </span>
                    )}
                </span>
            )}
            <div className="rich-text-field">
                <RichTextToolbar
                    editor={editor}
                    label={label}
                    onFigure={figures === undefined ? undefined : figure.pick}
                    figureBusy={figure.stage === 'uploading'}
                    onGap={gaps ? insertGap : undefined}
                />
                <div
                    ref={body}
                    className="rich-text-body"
                    onClick={blanks.onBlankClick}
                    onKeyDown={blanks.onBlankKeyDown}
                >
                    <EditorContent editor={editor} />
                    {stored === '' && <span className="rich-text-placeholder">{placeholder}</span>}
                </div>
            </div>
            <FigureStatus figure={figure} />
            {counter(stored, maxLength)}
            {hint && (
                <span id={hintId} className="hint">
                    {hint}
                </span>
            )}
            {shown && (
                <p id={errorId} role="alert" className="mt-1 text-xs text-rose-700">
                    {shown}
                </p>
            )}
            <input type="hidden" name={name} value={stored} />
        </div>
    );
}

/** A limit that only arrives as a wall is a trap, so the count shows early and turns amber near the end. */
function counter(markdown: string, maxLength?: number) {
    if (maxLength === undefined || markdown.length < Math.floor(maxLength * 0.8)) {
        return null;
    }

    const near = markdown.length >= Math.floor(maxLength * 0.96);

    return (
        <p className={`text-[11.5px] tnum ${near ? 'text-amber-800' : 'text-ink-500'}`} aria-live="polite">
            {`${markdown.length} of ${maxLength} characters`}
        </p>
    );
}
