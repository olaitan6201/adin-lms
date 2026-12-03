import { useRef, useState } from 'react';
import { Manuscript } from '@/components/learning/Manuscript';
import { Action } from '@/components/ui/controls/Action';
import type { ContentModule } from '@/types/registry/content';

const sections = [
    'Outcomes',
    'Worked example',
    'Practical exercise',
    'Revision questions',
    'Reading list',
    'Summary',
];

export function ManuscriptForm({ module }: { module: ContentModule }) {
    const [text, setText] = useState(module.objectives ?? '');
    const [preview, setPreview] = useState(false);
    const input = useRef<HTMLTextAreaElement>(null);

    function insert(section: string) {
        const at = input.current?.selectionEnd ?? text.length;
        const insertion = `\n\n## ${section}\n\n`;
        setText(text.slice(0, at) + insertion + text.slice(at));
        requestAnimationFrame(() => {
            input.current?.focus();
            input.current?.setSelectionRange(at + insertion.length, at + insertion.length);
        });
    }

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap gap-2">
                {sections.map((section) => (
                    <Action key={section} size="sm" onClick={() => insert(section)}>
                        {section}
                    </Action>
                ))}
            </div>
            <label className="block">
                <span className="label">Chapter text</span>
                <textarea
                    ref={input}
                    className="input block w-full"
                    rows={10}
                    maxLength={250000}
                    name="body"
                    value={text}
                    onChange={(event) => setText(event.currentTarget.value)}
                    aria-describedby="manuscript-hint"
                />
                <span id="manuscript-hint" className="hint">
                    A blank line separates paragraphs; start each list item with a dash.
                </span>
            </label>
            <Action
                size="sm"
                aria-expanded={preview}
                onClick={() => setPreview(!preview)}
            >
                Preview manuscript
            </Action>
            {preview && (
                <div className="rounded-lg border border-ink-100 p-4 text-[13px] text-ink-700">
                    <Manuscript text={text} />
                </div>
            )}
        </div>
    );
}
