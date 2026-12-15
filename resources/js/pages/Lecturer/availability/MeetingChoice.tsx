import { useState } from 'react';
import { ValidatedInput, ValidatedSelect } from '@/components/assessments/ValidatedFields';
import { Label } from '@/components/ui/label';
import { NativeSelectOption } from '@/components/ui/native-select';
import { Note } from '@/components/ui/feedback/Note';
import type { DeskProvider } from '@/types/lecturer/availability';
import { meetingProviders } from '@/types/lecturer/availability';

/** Mirrors `PublishSlotsRequest::providerHost`, which only accepts a link from its own provider's host. */
const LINKED_HINTS: Record<string, string> = {
    custom: 'Paste any secure HTTPS meeting link.',
    meet: 'Paste the meet.google.com link for this time.',
    zoom: 'Paste the zoom.us link for this time.',
};

const MINTED_HINT = 'A Jitsi room is issued for each time when you publish, and learners join it from their ask.';

/**
 * How a published time is joined. A linked provider takes a typed URL, which is why the link field only exists
 * for those; an embeddable provider mints its own room, so no link is asked for and none would be read.
 */
export function MeetingChoice() {
    const [provider, setProvider] = useState<DeskProvider | ''>('');
    const linked = meetingProviders.find((entry) => entry.value === provider)?.linked === true;

    function choose(value: string) {
        setProvider(value as DeskProvider | '');
    }

    return (
        <div className="grid min-w-0 gap-4">
            <Label className="grid min-w-0 gap-1.5 leading-normal">
                Meeting
                <ValidatedSelect
                    name="meetingProvider"
                    onChange={(event) => choose(event.target.value)}
                >
                    <NativeSelectOption value="">
                        No meeting link
                    </NativeSelectOption>
                    {meetingProviders.map((entry) => (
                        <NativeSelectOption
                            key={entry.value}
                            value={entry.value}
                        >
                            {entry.label}
                        </NativeSelectOption>
                    ))}
                </ValidatedSelect>
            </Label>
            {linked && (
                <Label className="grid min-w-0 gap-1.5 leading-normal">
                    Meeting link
                    <ValidatedInput
                        maxLength={2048}
                        name="meetingLink"
                        placeholder="https://"
                        type="url"
                    />
                    <span className="text-xs text-ink-500">
                        {LINKED_HINTS[provider] ?? LINKED_HINTS.custom}
                    </span>
                </Label>
            )}
            {!linked && provider !== '' && (
                <Note tone="sky">{MINTED_HINT}</Note>
            )}
        </div>
    );
}
