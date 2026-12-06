import Image from '@tiptap/extension-image';
import { Markdown } from '@tiptap/markdown';
import { useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useEffect, useImperativeHandle, useState, type Ref } from 'react';
import type { Extensions } from '@tiptap/core';
import { GapMarker } from './gapNode';
import { canonicaliseGaps } from './gapLetters';

export type RichTextFieldHandle = {
    insertHeading: (title: string) => void;
    insertText: (value: string) => void;
};

type EditorSetup = {
    /** The label element the editor announces itself with. */
    labelId: string;
    hintId?: string;
    required: boolean;
    /** What the record holds, which the editor renders once when it mounts. */
    value?: string | null;
    /** The desk's figures endpoint. Absent means the editor offers no picture at all. */
    figures?: string;
    /** Set when the question carries blanks; adds the gap tool and numbers them on the way out. */
    gaps?: boolean;
    /** The question as the editor holds it, before the blanks are renumbered for the wire. */
    onGaps?: (draft: string) => void;
    onChange?: (markdown: string) => void;
    ref?: Ref<RichTextFieldHandle>;
};

/** StarterKit, plus a picture tool only where figures are stored and a gap tool only where blanks are marked. */
function extensionsFor(figures?: string, gaps?: boolean): Extensions {
    const extensions: Extensions = [StarterKit, Markdown];

    if (figures !== undefined) {
        extensions.push(Image);
    }

    if (gaps === true) {
        extensions.push(GapMarker.configure({ interactive: true }));
    }

    return extensions;
}

/**
 * The editor behind a rich-text field, the draft it holds and the value it posts.
 *
 * Each blank keeps the letter it was created with while the question is being written, because that letter
 * is what ties an accepted-answer list to it; renumbering happens on the way out, so the author works with
 * their own letters and the record receives consecutive ones. The instance is rebuilt only when the set of
 * tools changes, which is why the draft reaches it as mount content rather than as a live option.
 */
export function useRichTextEditor({
    labelId,
    hintId,
    required,
    value,
    figures,
    gaps = false,
    onGaps,
    onChange,
    ref,
}: EditorSetup) {
    const [markdown, setMarkdown] = useState(value ?? '');
    const [revision, setRevision] = useState(0);

    function publish(written: string) {
        setMarkdown(written);
        onGaps?.(written);
        onChange?.(gaps ? canonicaliseGaps(written) : written);
    }

    const editor = useEditor({
        extensions: extensionsFor(figures, gaps),
        content: markdown,
        contentType: 'markdown',
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'rich-text-surface',
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': labelId,
                ...(required ? { 'aria-required': 'true' } : {}),
                ...(hintId === undefined ? {} : { 'aria-describedby': hintId }),
            },
        },
        onCreate: ({ editor: current }) => {
            publish(current.getMarkdown());
        },
        onUpdate: ({ editor: current }) => {
            publish(current.getMarkdown());
        },
    }, [figures === undefined, gaps]);

    useEffect(() => {
        if (editor === null) {
            return;
        }

        const repaint = () => setRevision((revision) => revision + 1);
        editor.on('transaction', repaint);

        return () => {
            editor.off('transaction', repaint);
        };
    }, [editor]);

    useImperativeHandle(
        ref,
        () => ({
            insertHeading(title: string) {
                editor
                    ?.chain()
                    .focus()
                    .insertContent({
                        type: 'heading',
                        attrs: { level: 2 },
                        content: [{ type: 'text', text: title }],
                    })
                    .run();
            },
            insertText(text: string) {
                editor?.chain().focus().insertContent({ type: 'text', text }).run();
            },
        }),
        [editor],
    );

    const stored = gaps ? canonicaliseGaps(markdown) : markdown;

    /**
     * The editor, the markdown it holds and the markdown it posts.
     *
     * `revision` moves with every transaction, which is how a caller repaints the blanks it labels: their
     * numbering and their answer state live with the form, not in the text the record receives.
     */
    return { editor, publish, stored, revision };
}
