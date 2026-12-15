import { CourseDisclosure } from '@/components/learning/CourseDisclosure';
import { Label } from '@/components/ui/label';
import { Input } from '@/components/ui/input';
import { NativeSelect, NativeSelectOption } from '@/components/ui/native-select';
import { EntryForm, localInput } from './EntryForm';
import type { Choice, Session } from './contracts';

/**
 * The session the desk is editing against. Allocated lecturers share a classroom, so the form carries the
 * revision it read and states who last saved; a save made against an older revision is refused by name.
 */
function savedByLine(session: Session) {
    if (session.last_edited_by) {
        return `Revision ${session.revision ?? 1}, last changed by ${session.last_edited_by}.`;
    }

    return `Revision ${session.revision ?? 1}, with no earlier editor recorded.`;
}

export function ClassScheduleForm({
    action,
    session,
    statuses,
    materials,
}: {
    action: string;
    statuses: string[];
    session?: Session;
    materials: Choice[];
}) {
    return (
        <CourseDisclosure label={session ? 'Edit session' : 'Schedule a class'}>
            <EntryForm action={action} label="Save session" originalTimes={session}>
                {session && session.revision !== undefined && (
                    <div className="grid gap-1">
                        <input type="hidden" name="expected_revision" value={session.revision} />
                        <p className="text-xs text-ink-500">{savedByLine(session)}</p>
                    </div>
                )}
                <Label className="grid gap-2">
                    Class title
                    <Input name="title" required defaultValue={session?.title} />
                </Label>
                <Label className="grid gap-2">
                    Starts
                    <Input
                        type="datetime-local"
                        name="starts_at"
                        required
                        defaultValue={localInput(session?.starts_at)}
                    />
                </Label>
                <Label className="grid gap-2">
                    Ends
                    <Input
                        type="datetime-local"
                        name="ends_at"
                        required
                        defaultValue={localInput(session?.ends_at)}
                    />
                </Label>
                <Label className="grid gap-2">
                    Meeting link (HTTPS)
                    <Input type="url" name="meeting_url" defaultValue={session?.meeting_url || ''} />
                </Label>
                <Label className="grid gap-2">
                    Recording or alternative
                    <NativeSelect name="recording_material_id" defaultValue={session?.recording_material_id || ''}>
                        <NativeSelectOption value="">None</NativeSelectOption>
                        {materials.map((m) => (
                            <NativeSelectOption key={m.id} value={m.id}>
                                {m.title}
                            </NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
                <Label className="grid gap-2">
                    Status
                    <NativeSelect name="status" defaultValue={session?.status}>
                        {statuses.map((s) => (
                            <NativeSelectOption key={s}>{s}</NativeSelectOption>
                        ))}
                    </NativeSelect>
                </Label>
            </EntryForm>
        </CourseDisclosure>
    );
}
