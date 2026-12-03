import type { Editor } from '@tiptap/react';
import {
    Bold,
    Code,
    Heading2,
    Italic,
    List,
    ListOrdered,
    Quote,
    Redo2,
    RemoveFormatting,
    Strikethrough,
    Undo2,
    type LucideIcon,
} from 'lucide-react';

type Tool = {
    label: string;
    icon: LucideIcon;
    run: (editor: Editor) => void;
    active: (editor: Editor) => boolean;
    enabled?: (editor: Editor) => boolean;
};

const groups: Tool[][] = [
    [
        {
            label: 'Undo',
            icon: Undo2,
            run: (editor) => editor.chain().focus().undo().run(),
            active: () => false,
            enabled: (editor) => editor.can().undo(),
        },
        {
            label: 'Redo',
            icon: Redo2,
            run: (editor) => editor.chain().focus().redo().run(),
            active: () => false,
            enabled: (editor) => editor.can().redo(),
        },
    ],
    [
        {
            label: 'Bold',
            icon: Bold,
            run: (editor) => editor.chain().focus().toggleBold().run(),
            active: (editor) => editor.isActive('bold'),
        },
        {
            label: 'Italic',
            icon: Italic,
            run: (editor) => editor.chain().focus().toggleItalic().run(),
            active: (editor) => editor.isActive('italic'),
        },
        {
            label: 'Strikethrough',
            icon: Strikethrough,
            run: (editor) => editor.chain().focus().toggleStrike().run(),
            active: (editor) => editor.isActive('strike'),
        },
        {
            label: 'Inline code',
            icon: Code,
            run: (editor) => editor.chain().focus().toggleCode().run(),
            active: (editor) => editor.isActive('code'),
        },
    ],
    [
        {
            label: 'Heading',
            icon: Heading2,
            run: (editor) => editor.chain().focus().toggleHeading({ level: 2 }).run(),
            active: (editor) => editor.isActive('heading', { level: 2 }),
        },
        {
            label: 'Quote',
            icon: Quote,
            run: (editor) => editor.chain().focus().toggleBlockquote().run(),
            active: (editor) => editor.isActive('blockquote'),
        },
        {
            label: 'Bullet list',
            icon: List,
            run: (editor) => editor.chain().focus().toggleBulletList().run(),
            active: (editor) => editor.isActive('bulletList'),
        },
        {
            label: 'Numbered list',
            icon: ListOrdered,
            run: (editor) => editor.chain().focus().toggleOrderedList().run(),
            active: (editor) => editor.isActive('orderedList'),
        },
    ],
    [
        {
            label: 'Clear formatting',
            icon: RemoveFormatting,
            run: (editor) => editor.chain().focus().unsetAllMarks().clearNodes().run(),
            active: () => false,
        },
    ],
];

export function RichTextToolbar({ editor, label }: { editor: Editor | null; label: string }) {
    return (
        <div className="rich-text-toolbar" role="toolbar" aria-label={`${label} formatting`}>
            {groups.map((group, index) => (
                <div className="rich-text-group" key={index}>
                    {group.map((tool) => {
                        const Icon = tool.icon;
                        const pressed = editor !== null && tool.active(editor);
                        const disabled =
                            editor === null || (tool.enabled !== undefined && !tool.enabled(editor));

                        return (
                            <button
                                key={tool.label}
                                type="button"
                                className={pressed ? 'rich-text-tool is-active' : 'rich-text-tool'}
                                aria-label={tool.label}
                                aria-pressed={pressed}
                                title={tool.label}
                                disabled={disabled}
                                onClick={() => editor && tool.run(editor)}
                            >
                                <Icon size={15} strokeWidth={2} aria-hidden />
                            </button>
                        );
                    })}
                </div>
            ))}
        </div>
    );
}
