import { useRef, useState } from 'react';
import { Manuscript } from '@/components/learning/Manuscript';
import { Action } from '@/components/ui/controls/Action';
import { RichTextField, type RichTextFieldHandle } from '@/components/ui/controls/RichTextField';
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
    const input = useRef<RichTextFieldHandle>(null);

    return (
        <div className="space-y-4">
            <div className="flex flex-wrap gap-2">
                {sections.map((section) => (
                    <Action key={section} size="sm" onClick={() => input.current?.insertHeading(section)}>
                        {section}
                    </Action>
                ))}
            </div>
            <RichTextField
                ref={input}
                name="body"
                label="Chapter text"
                value={module.objectives}
                hint="Saved as markdown, the same format learners and exports read."
                onChange={setText}
            />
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
