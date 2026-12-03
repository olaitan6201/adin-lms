import { Label } from '@/components/ui/label';
import { Button } from '@/components/ui/button';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { useRef, useState, type ChangeEvent } from 'react';
import { RichTextField, type RichTextFieldHandle } from '@/components/ui/controls/RichTextField';
import { Manuscript } from './Manuscript';
import type { Choice, Lesson } from './contracts';

type ManuscriptEditorProps = {
    lesson?: Lesson;
    quizzes: Choice[];
};

export function ManuscriptEditor({ lesson, quizzes }: ManuscriptEditorProps) {
    const [text, setText] = useState(lesson?.body || '');
    const [preview, setPreview] = useState(false);
    const field = useRef<RichTextFieldHandle>(null);

    function insertHeading(name: string) {
        field.current?.insertHeading(name);
    }

    function insertQuiz(event: ChangeEvent<HTMLSelectElement>) {
        const quiz = quizzes.find((choice) => choice.id === event.currentTarget.value);
        if (quiz) {
            field.current?.insertText(`[${quiz.title}](${quiz.id})`);
        }

        event.currentTarget.value = '';
    }

    function insertResource(event: ChangeEvent<HTMLSelectElement>) {
        const resourceId = event.currentTarget.value;
        if (resourceId) {
            field.current?.insertText(`{{resource:${resourceId}}}`);
        }

        event.currentTarget.value = '';
    }

    return (
        <fieldset className="space-y-3">
            <legend className="font-semibold">Chapter manuscript</legend>
            <p>Insert a section or write your own. Formatting is saved as markdown.</p>
            <div className="flex flex-wrap gap-2">
                {[
                    'Outcomes',
                    'Worked example',
                    'Practical exercise',
                    'Revision questions',
                    'Reading list',
                    'Summary',
                ].map((name) => (
                    <Button
                        variant="outline"
                        type="button"
                        key={name}
                        onClick={() => insertHeading(name)}
                    >
                        {name}
                    </Button>
                ))}
            </div>
            {quizzes.length > 0 && (
                <Label className="grid gap-2">
                    Insert quiz link
                    <NativeSelect defaultValue="" onChange={insertQuiz}>
                        <NativeSelectOption value="">Choose a quiz</NativeSelectOption>
                        {quizzes.map((q) => (
                            <NativeSelectOption value={q.id} key={q.id}>
                                {q.title}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
            )}
            {!!lesson?.materials.length && (
                <Label className="grid gap-2">
                    Insert learning resource
                    <NativeSelect defaultValue="" onChange={insertResource}>
                        <NativeSelectOption value="">Choose a resource</NativeSelectOption>
                        {lesson.materials.map((m) => (
                            <NativeSelectOption value={m.id} key={m.id}>
                                {m.title}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
            )}
            <RichTextField
                ref={field}
                name="body"
                label="Lesson text (outcomes, examples, exercises and references)"
                value={lesson?.body}
                onChange={setText}
            />
            <Button
                variant="outline"
                type="button"
                aria-expanded={preview}
                onClick={() => setPreview(!preview)}
            >
                Preview manuscript
            </Button>
            {preview && <Manuscript text={text} />}
        </fieldset>
    );
}
