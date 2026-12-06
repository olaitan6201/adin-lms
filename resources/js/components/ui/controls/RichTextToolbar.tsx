import type { Editor } from '@tiptap/react';
import { SquareDashed } from 'lucide-react';
import { FigureButton } from './FigureButton';
import { countGaps } from './gapNode';
import { maximumGapNodes } from './gapLetters';
import { toolGroups } from './richTextTools';

export function RichTextToolbar({
    editor,
    label,
    onFigure,
    figureBusy = false,
    onGap,
}: {
    editor: Editor | null;
    label: string;
    /** Present when the desk accepts a figure upload; the endpoint lives with the caller. */
    onFigure?: (file: File) => void;
    figureBusy?: boolean;
    /** Present when the question is allowed blanks; the button writes the next one at the caret. */
    onGap?: () => void;
}) {
    const full = countGaps(editor) >= maximumGapNodes;

    return (
        <div className="rich-text-toolbar" role="toolbar" aria-label={`${label} formatting`}>
            {toolGroups.map((group, index) => (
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
            {(onFigure || onGap) && (
                <div className="rich-text-group gap-1">
                    {onGap && (
                        <button
                            type="button"
                            className="rich-text-tool"
                            aria-label="Insert gap"
                            title={full ? 'Up to 10 gaps per question' : 'Insert gap'}
                            disabled={editor === null || full}
                            onClick={onGap}
                        >
                            <SquareDashed size={15} strokeWidth={2} aria-hidden />
                        </button>
                    )}
                    {onFigure && (
                        <FigureButton
                            onPick={onFigure}
                            busy={figureBusy}
                            disabled={editor === null}
                        />
                    )}
                </div>
            )}
        </div>
    );
}
