import { Form } from '@inertiajs/react';
import { MeetingChoice } from './MeetingChoice';
import { TimeEntries } from './TimeEntries';
import { ValidatedInput, ValidatedSelect, ValidatedTextarea } from '@/components/assessments/ValidatedFields';
import { SearchableSelect } from '@/components/forms/SearchableSelect';
import { FormFeedback } from '@/components/forms/FormFeedback';
import { Button } from '@/components/ui/button';
import { Card } from '@/components/ui/layout/Card';
import { Label } from '@/components/ui/label';
import { NativeSelectOption } from '@/components/ui/native-select';
import { briefMax, publishCapacityMax, publishDurations } from '@/types/lecturer/availability';

const SUBMIT = 'Publish these times';
const COURSE_HINT = 'Search by course code or title. Only offerings you teach are listed.';
const CARD_SUBTITLE = 'One topic, the times it runs at, and how many learners may hold a seat.';

type Props = {
    coursesHref: string;
    publishUrl: string;
};

/**
 * Putting a time on the board. Every field is named as `PublishSlotsRequest` validates it, so a refused publish
 * comes back to the entry that caused it, and the seat count and length are the ones the writer persists. The
 * course is chosen from the scoped lookup and never typed — `offering` is an id the server revalidates on submit.
 */
export function PublishTimes({ coursesHref, publishUrl }: Props) {
    return (
        <Card
            bodyClassName="p-5"
            subtitle={CARD_SUBTITLE}
            title="Offer a new time"
        >
            <Form
                action={publishUrl}
                className="grid min-w-0 gap-4"
                method="post"
            >
                {({ errors, processing }) => (
                    <FormFeedback errors={errors}>
                        <Label className="grid min-w-0 gap-1.5 leading-normal">
                            Topic
                            <ValidatedInput
                                maxLength={191}
                                name="topic"
                                placeholder="Final year project check-in"
                                required
                            />
                        </Label>
                        <Label className="grid min-w-0 gap-1.5 leading-normal">
                            What the time is for (optional)
                            <ValidatedTextarea
                                maxLength={briefMax}
                                name="brief"
                                rows={3}
                            />
                        </Label>
                        <SearchableSelect
                            error={errors.offering}
                            href={coursesHref}
                            hint={COURSE_HINT}
                            label="Course offering (optional)"
                            name="offering"
                        />
                        <TimeEntries
                            processing={processing}
                            timesError={errors.times}
                        />
                        <div className="grid grid-cols-1 gap-4 sm:grid-cols-2">
                            <Label className="grid min-w-0 gap-1.5 leading-normal">
                                Length
                                <ValidatedSelect
                                    defaultValue={30}
                                    name="duration"
                                    required
                                >
                                    {publishDurations.map((minutes) => (
                                        <NativeSelectOption
                                            key={minutes}
                                            value={minutes}
                                        >
                                            {`${minutes} minutes`}
                                        </NativeSelectOption>
                                    ))}
                                </ValidatedSelect>
                            </Label>
                            <Label className="grid min-w-0 gap-1.5 leading-normal">
                                Seats
                                <ValidatedInput
                                    defaultValue={1}
                                    max={publishCapacityMax}
                                    min={1}
                                    name="capacity"
                                    required
                                    type="number"
                                />
                            </Label>
                        </div>
                        <MeetingChoice />
                        <Button
                            disabled={processing}
                            type="submit"
                        >
                            {processing ? 'Publishing…' : SUBMIT}
                        </Button>
                    </FormFeedback>
                )}
            </Form>
        </Card>
    );
}
