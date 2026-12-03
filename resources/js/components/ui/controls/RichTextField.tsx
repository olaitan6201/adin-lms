import { Markdown } from '@tiptap/markdown';
import { EditorContent, useEditor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { useEffect, useId, useImperativeHandle, useState, type Ref } from 'react';
import { RichTextToolbar } from './RichTextToolbar';

export type RichTextFieldHandle = {
    insertHeading: (title: string) => void;
    insertText: (value: string) => void;
};

type RichTextFieldProps = {
    name: string;
    label: string;
    value?: string | null;
    hint?: string;
    onChange?: (markdown: string) => void;
    ref?: Ref<RichTextFieldHandle>;
};

export function RichTextField({
    name,
    label,
    value,
    hint,
    onChange,
    ref,
}: RichTextFieldProps) {
    const labelId = useId();
    const hintId = useId();
    const [markdown, setMarkdown] = useState(value ?? '');
    const [, setRevision] = useState(0);

    const editor = useEditor({
        extensions: [StarterKit, Markdown],
        content: value ?? '',
        contentType: 'markdown',
        immediatelyRender: false,
        editorProps: {
            attributes: {
                class: 'rich-text-surface',
                role: 'textbox',
                'aria-multiline': 'true',
                'aria-labelledby': labelId,
                ...(hint ? { 'aria-describedby': hintId } : {}),
            },
        },
        onUpdate: ({ editor: current }) => {
            const next = current.getMarkdown();
            setMarkdown(next);
            onChange?.(next);
        },
    });

    useEffect(() => {
        if (editor === null) {
            return;
        }

        const refresh = () => setRevision((revision) => revision + 1);
        editor.on('transaction', refresh);

        return () => {
            editor.off('transaction', refresh);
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

    return (
        <div>
            <span id={labelId} className="label">
                {label}
            </span>
            <div className="rich-text-field">
                <RichTextToolbar editor={editor} label={label} />
                <div className="rich-text-body">
                    <EditorContent editor={editor} />
                    {markdown === '' && (
                        <span className="rich-text-placeholder">Start writing…</span>
                    )}
                </div>
            </div>
            {hint && (
                <span id={hintId} className="hint">
                    {hint}
                </span>
            )}
            <input type="hidden" name={name} value={markdown} />
        </div>
    );
}
