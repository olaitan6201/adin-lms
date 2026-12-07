<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\QuestionBank;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * The desk form that schedules a sitting on an unconfigured examination item. Both desks authorise
 * their own audience; what the item, the window and the paper have to satisfy belongs to the assessment
 * domain, as does the payload the scheduling service writes.
 *
 * The window arrives as the browser read it: an instant in the editor's own offset. Rewriting it as
 * application-timezone wall times keeps the ordered rules and the stored column on one clock.
 */
abstract class DeskScheduleRequest extends ExamSetupRequest
{
    /** @var list<string> */
    private const WINDOW = ['opens_at', 'closes_at'];

    private ?AssessmentItem $item = null;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item' => ['required', 'uuid', 'exists:assessment_items,id'],
            'title' => ['required', 'string', 'max:191'],
        ] + parent::rules();
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->refuseUnusableItem($validator);
            },
            function (Validator $validator): void {
                $this->refuseUnusableBanks($validator);
            },
        ];
    }

    protected function prepareForValidation(): void
    {
        $timezone = (string) config('app.timezone');
        $window = [];

        foreach (self::WINDOW as $field) {
            $value = $this->input($field);

            if (! is_string($value) || trim($value) === '') {
                continue;
            }

            try {
                $instant = CarbonImmutable::parse($value, $timezone);
            } catch (InvalidFormatException) {
                continue;
            }

            $window[$field] = $instant->setTimezone($timezone)->format('Y-m-d H:i:s');
        }

        $this->merge($window);
    }

    /**
     * The payload the scheduling service writes. One attempt is the service's rule rather than a choice,
     * and the questions carry the marks the author set: nothing is picked or weighed on their behalf.
     *
     * @return array<string, mixed>
     */
    public function sitting(): array
    {
        return [
            'title' => (string) $this->validated('title'),
            'opens_at' => $this->validated('opens_at'),
            'closes_at' => $this->validated('closes_at'),
            'duration_seconds' => $this->validated('duration_seconds'),
            'shuffle' => $this->boolean('shuffle_choices'),
            'shuffle_questions' => $this->boolean('shuffle_questions'),
            'banks' => array_map(fn (mixed $id): string => (string) $id, (array) $this->validated('banks')),
            'obtainable' => (string) $this->validated('obtainable'),
            'paper' => $this->paper(),
        ];
    }

    /**
     * An item that is not an examination, or one a sitting already took, is not a schedule target.
     */
    private function refuseUnusableItem(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $item = $this->named();

        if ($item?->kind !== ItemKind::Exam) {
            $validator->errors()->add('item', 'Choose an assessment item of the examination kind.');

            return;
        }

        if (Examination::where('item_id', $item->id)->exists()) {
            $validator->errors()->add('item', 'That item already has an examination.');
        }
    }

    /**
     * @return list<array{question: string, points: string}>
     */
    private function paper(): array
    {
        return array_values(array_map(
            fn (array $row): array => [
                'question' => (string) $row['question'],
                'points' => (string) $row['points'],
            ],
            (array) $this->validated('paper'),
        ));
    }

    /**
     * A bank the item's course does not hold is another course's paper. Which questions a held bank may
     * carry is decided where the paper is written, not here.
     */
    private function refuseUnusableBanks(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $chosen = array_map(fn (mixed $id): string => (string) $id, (array) $this->input('banks'));
        $held = $this->courseBanks($chosen)->keys()->all();

        if (array_diff($chosen, $held) !== []) {
            $validator->errors()->add('banks', 'Choose question banks that belong to the course of this item.');
        }
    }

    /**
     * The named banks that belong to the item's course, keyed by id with the topic as the value.
     *
     * @param  list<string>  $chosen
     * @return Collection<string, string>
     */
    private function courseBanks(array $chosen): Collection
    {
        $courseId = $this->scheduled()->gradebook?->offering?->curriculumCourse?->course_id;

        return $courseId === null
            ? collect()
            : QuestionBank::where('course_id', (string) $courseId)->whereIn('id', $chosen)->pluck('topic', 'id');
    }

    /**
     * The item the payload names, with the course chain its banks hang off. A payload that names nothing
     * readable is the `item` rule's to answer for, not a lookup failure here.
     */
    private function named(): ?AssessmentItem
    {
        $id = $this->input('item');

        return $this->item ??= is_string($id)
            ? AssessmentItem::with('gradebook.offering.curriculumCourse')->find($id)
            : null;
    }

    /** The item the sitting is filed on; the `exists` rule proved it resolves. */
    private function scheduled(): AssessmentItem
    {
        return $this->named() ?? abort(404);
    }
}
