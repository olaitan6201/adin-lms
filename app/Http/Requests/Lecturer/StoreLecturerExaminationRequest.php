<?php

namespace App\Http\Requests\Lecturer;

use App\Http\Requests\Assessment\DeskScheduleRequest;
use App\Models\AssessmentItem;
use App\Models\QuestionBank;
use App\Services\Lecturer\LecturerCbtScope;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Support\Collection;
use Illuminate\Validation\Validator;

/**
 * Scheduling a sitting from the lecturer desk. The lecturer names the course banks and the window; the
 * questions, the attempt count and the paper's shape follow from that choice, so the row payload the
 * officer desk posts is refused here. The controller confirms the item belongs to an offering this
 * lecturer teaches, which is the same ownership the examination office acts under for that offering.
 */
final class StoreLecturerExaminationRequest extends DeskScheduleRequest
{
    /** @var list<string> */
    private const WINDOW = ['opens_at', 'closes_at'];

    private ?AssessmentItem $item = null;

    public function authorize(LecturerCbtScope $scope): bool
    {
        $user = $this->user();

        if ($user?->lecturer === null) {
            return false;
        }

        $item = $this->named();

        if ($item !== null) {
            abort_unless($scope->teachesItem($user, $item), 404);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'item' => ['required', 'uuid', 'exists:assessment_items,id'],
            'title' => ['required', 'string', 'max:191'],
            'opens_at' => ['required', 'date'],
            'closes_at' => ['required', 'date', 'after:opens_at'],
            'duration_seconds' => ['required', 'integer', 'between:1,86400'],
            'shuffle_choices' => ['nullable', 'boolean'],
            'shuffle_questions' => ['nullable', 'boolean'],
            'banks' => ['required', 'array', 'min:1', 'max:200'],
            'banks.*' => ['required', 'uuid', 'distinct'],
            'max_attempts' => ['prohibited'],
            'questions' => ['prohibited'],
            'selections' => ['prohibited'],
            'slots' => ['prohibited'],
            'draws' => ['prohibited'],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'max_attempts.prohibited' => 'A scheduled sitting is attempted once.',
            'questions.prohibited' => 'Choose the course banks to draw from; the desk picks the questions.',
            'selections.prohibited' => 'Choose the course banks to draw from; the desk picks the questions.',
            'slots.prohibited' => 'Choose the course banks to draw from; the desk fills the paper.',
            'draws.prohibited' => 'Choose the course banks to draw from; the desk weights the paper.',
        ];
    }

    /**
     * The browser posts instants in the editor's own offset. Rewriting them as application-timezone wall
     * times keeps the ordered rules and the stored column on one clock.
     */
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

    /** @return list<callable> */
    public function after(): array
    {
        return [
            ...parent::after(),
            function (Validator $validator): void {
                if ($validator->errors()->isNotEmpty()) {
                    return;
                }

                $chosen = array_map(fn (mixed $id): string => (string) $id, (array) $this->input('banks'));
                $this->refuseUnusableBanks($validator, $chosen);
            },
        ];
    }

    /**
     * The payload the scheduling service writes. One attempt is the service's rule rather than a choice,
     * and the banks are handed over unweighed: the drawing service decides how each fills the paper.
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
        ];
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
     * A bank the item's course does not hold is another lecturer's paper; whether a held bank can fill a
     * sitting is the drawing service's decision.
     *
     * @param  list<string>  $chosen
     */
    private function refuseUnusableBanks(Validator $validator, array $chosen): void
    {
        $foreign = array_values(array_diff($chosen, $this->courseBanks($chosen)->keys()->all()));

        if ($foreign !== []) {
            $validator->errors()->add('banks', 'Choose question banks that belong to the course of this item.');
        }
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
