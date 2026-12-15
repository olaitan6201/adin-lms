import type { ContentDefaults, ContentModule } from '@/types/registry/content';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import { DeskSelect, DeskText } from './Fields';

const availability = [
    { value: '1', label: 'Published to learners' },
    { value: '0', label: 'Draft, hidden from learners' },
];

const activityTypes = [
    { value: '', label: 'Not classified' },
    { value: 'lecture', label: 'Lecture' },
    { value: 'reading', label: 'Reading' },
    { value: 'tutorial', label: 'Tutorial' },
    { value: 'practical', label: 'Practical' },
    { value: 'workshop', label: 'Workshop' },
    { value: 'seminar', label: 'Seminar' },
];

export function LessonForm({
    module,
    defaults,
}: {
    module: ContentModule | null;
    defaults: ContentDefaults;
}) {
    return (
        <div className="space-y-3">
            {module && (
                <div className="space-y-2">
                    <input type="hidden" name="expected_revision" value={module.revision} />
                    <p className="hint">
                        {module.lastEditedBy
                            ? `Revision ${module.revision}, last changed by ${module.lastEditedBy}.`
                            : `Revision ${module.revision}, with no earlier editor recorded.`}
                    </p>
                </div>
            )}
            <DeskText
                name="title"
                label="Topic title"
                required
                value={module?.title}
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
                name="activity_type"
                label="Activity type"
                required={false}
                value={module?.activity ?? ''}
                options={activityTypes}
            />
            <DeskText
                name="duration_minutes"
                label="Planned length in minutes"
                type="number"
                value={module?.duration}
                hint="How long the lesson is meant to take. Leave empty when the lesson has no fixed length."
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
