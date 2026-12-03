import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { RichTextField } from '@/components/ui/controls/RichTextField';
import type { ContentModule } from '@/types/registry/content';
import { DeskFile, DeskSelect, DeskText } from './Fields';

const downloads = [
    { value: '1', label: 'Allow download' },
    { value: '0', label: 'View only in the reader' },
];

export function ResourceForm({ lessonHref, lesson }: { lessonHref: string; lesson: ContentModule | null }) {
    return (
        <div className="space-y-3">
            <SearchableSelect
                href={lessonHref}
                name="lesson"
                label="Attach to lesson"
                hint="Search the lessons in this offering."
                required
                initialValue={lesson?.id}
                initialLabel={lesson?.title}
            />
            <DeskText
                name="title"
                label="Resource title"
                required
            />
            <RichTextField
                name="body"
                label="Text content"
                hint="Required when no file or link is attached. Saved as markdown."
            />
            <DeskText
                name="external_url"
                label="External link"
                type="url"
                hint="An https link to the material."
            />
            <DeskFile
                name="file"
                label="File"
                hint="A private upload validated on the server."
            />
            <DeskSelect
                name="download_allowed"
                label="Download"
                value="1"
                options={downloads}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <DeskText
                    name="opens_at"
                    label="Available from"
                    type="datetime-local"
                />
                <DeskText
                    name="closes_at"
                    label="Available until"
                    type="datetime-local"
                />
            </div>
        </div>
    );
}
