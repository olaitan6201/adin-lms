import { RichTextField } from '@/components/ui/controls/RichTextField';
import { DeskFile, DeskSelect, DeskText } from './Fields';

const downloads = [
    { value: '1', label: 'Allow download' },
    { value: '0', label: 'View only in the reader' },
];

export function ResourceForm({
    title = '',
    body = '',
    externalUrl = '',
    downloadAllowed = '1',
    opensAt = null,
    closesAt = null,
}: {
    title?: string;
    body?: string;
    externalUrl?: string;
    downloadAllowed?: string;
    opensAt?: string | null;
    closesAt?: string | null;
}) {
    return (
        <div className="space-y-3">
            <DeskText
                name="title"
                label="Resource title"
                value={title}
                required
            />
            <RichTextField
                name="body"
                label="Text content"
                value={body}
                hint="Required when no file or link is attached. Saved as markdown."
            />
            <DeskText
                name="external_url"
                label="External link"
                type="url"
                value={externalUrl}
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
                value={downloadAllowed}
                options={downloads}
            />
            <div className="grid gap-3 sm:grid-cols-2">
                <DeskText
                    name="opens_at"
                    label="Available from"
                    type="datetime-local"
                    value={opensAt}
                />
                <DeskText
                    name="closes_at"
                    label="Available until"
                    type="datetime-local"
                    value={closesAt}
                />
            </div>
        </div>
    );
}
