import { EditorContent, useEditor, type Editor } from '@tiptap/react';
import StarterKit from '@tiptap/starter-kit';
import { Markdown } from '@tiptap/markdown';
import { useEffect, useId, useImperativeHandle, useState, type Ref } from 'react';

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

type Tool = {
    label: string;
    text: string;
    format: string;
    run: (editor: Editor) => void;
    active: (editor: Editor) => boolean;
};

const tools: Tool[] = [
    {
        label: 'Bold',
        text: 'B',
        format: 'font-bold',
        run: (editor) => editor.chain().focus().toggleBold().run(),
        active: (editor) => editor.isActive('bold'),
    },
    {
        label: 'Italic',
        text: 'I',
        format: 'italic',
        run: (editor) => editor.chain().focus().toggleItalic().run(),
        active: (editor) => editor.isActive('italic'),
    },
    {
        label: 'Heading',
        text: 'H2',
        format: 'text-[11px] font-semibold tracking-wide',
        run: (editor) => editor.chain().focus().toggleHeading({ level: 2 }).run(),
        active: (editor) => editor.isActive('heading', { level: 2 }),
    },
    {
        label: 'Bullet list',
        text: '• List',
        format: '',
        run: (editor) => editor.chain().focus().toggleBulletList().run(),
        active: (editor) => editor.isActive('bulletList'),
    },
    {
        label: 'Numbered list',
        text: '1. List',
        format: '',
        run: (editor) => editor.chain().focus().toggleOrderedList().run(),
        active: (editor) => editor.isActive('orderedList'),
    },
];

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
                <div className="rich-text-toolbar" role="toolbar" aria-label={`${label} formatting`}>
                    {tools.map((tool) => {
                        const active = editor !== null && tool.active(editor);

                        return (
                            <button
                                key={tool.label}
                                type="button"
                                className={`btn btn-sm ${tool.format} ${active ? 'btn-dark' : 'btn-outline'}`}
                                aria-label={tool.label}
                                aria-pressed={active}
                                title={tool.label}
                                onClick={() => editor && tool.run(editor)}
                            >
                                {tool.text}
                            </button>
                        );
                    })}
                </div>
                <EditorContent editor={editor} />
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
