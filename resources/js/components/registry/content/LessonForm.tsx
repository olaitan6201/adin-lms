import type { ContentDefaults, ContentModule } from '@/types/registry/content';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import { DeskSelect, DeskText } from './Fields';

const availability = [
    { value: '1', label: 'Published to learners' },
    { value: '0', label: 'Draft, hidden from learners' },
];

export function LessonForm({
    module,
    defaults,
    initialKind,
}: {
    module: ContentModule | null;
    defaults: ContentDefaults;
    initialKind?: string;
}) {
    const kinds = defaults.kinds.map((kind) => ({ value: kind, label: kind }));

    return (
        <div className="space-y-3">
            <DeskText
                name="title"
                label="Topic title"
                required
                value={module?.title}
            />
            <DeskSelect
                name="kind"
                label="Lesson kind"
                value={module?.kind ?? initialKind}
                options={kinds}
            />
            <RichTextField
                name="body"
                label="Objectives"
                value={module?.objectives}
                hint="What a learner should be able to do after this lesson."
            />
            <DeskText
                name="position"
                label="Order in the register"
                type="number"
                required
                value={module?.order ?? defaults.position}
            />
            <DeskSelect
                name="published"
                label="Availability"
                value={module ? (module.published ? '1' : '0') : '1'}
                options={availability}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <DeskText
                    name="opens_at"
                    label="Opens at"
                    type="datetime-local"
                    value={module?.opensAt}
                />
                <DeskText
                    name="closes_at"
                    label="Closes at"
                    type="datetime-local"
                    value={module?.closesAt}
                />
            </div>
        </div>
    );
}
