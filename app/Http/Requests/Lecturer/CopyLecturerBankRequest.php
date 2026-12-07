<?php

namespace App\Http\Requests\Lecturer;

use App\Models\Offering;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\Lecturer\LecturerCbtScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Reusing a bank on another offering. Both records come from a desk lookup, so no identifier is typed
 * from memory and the server revalidates each one. Whether this lecturer teaches either offering is
 * ownership, answered by the controller; what the copy can actually produce is a data question,
 * answered here.
 */
final class CopyLecturerBankRequest extends FormRequest
{
    private ?QuestionBank $source = null;

    private ?Offering $target = null;

    public function authorize(LecturerCbtScope $scope): bool
    {
        $user = $this->user();

        if ($user?->lecturer === null) {
            return false;
        }

        $source = $this->foundSource();

        if ($source !== null) {
            abort_unless($scope->teachesBank($user, $source), 404);
        }

        $target = $this->foundTarget();

        if ($target !== null) {
            abort_unless($scope->teaches($user, (string) $target->id), 404);
        }

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_bank' => ['required', 'uuid', 'exists:question_banks,id'],
            'offering' => ['required', 'uuid', 'exists:offerings,id'],
            'title' => ['required', 'string', 'max:191'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->refuseBarrenSource($validator);
            },
            function (Validator $validator): void {
                $this->refuseTakenTitle($validator);
            },
        ];
    }

    /** The bank whose questions are reused; the `exists` rule proved it resolves. */
    public function source(): QuestionBank
    {
        return $this->foundSource() ?? abort(404);
    }

    /** The offering whose course receives the copy; the `exists` rule proved it resolves. */
    public function target(): Offering
    {
        return $this->foundTarget() ?? abort(404);
    }

    /**
     * The named bank when the payload names one that exists. A payload that names none is the `from_bank`
     * rule's to answer for, so this stays a lookup rather than a failure.
     */
    private function foundSource(): ?QuestionBank
    {
        $id = $this->input('from_bank');

        return $this->source ??= is_string($id) ? QuestionBank::find($id) : null;
    }

    /** The named offering when the payload names one that exists. */
    private function foundTarget(): ?Offering
    {
        $id = $this->input('offering');

        return $this->target ??= is_string($id)
            ? Offering::with('curriculumCourse:id,course_id')->find($id)
            : null;
    }

    private function refuseBarrenSource(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if (! Question::where('bank_id', $this->source()->id)->exists()) {
            $validator->errors()->add('from_bank', 'That bank holds no questions to copy yet.');
        }
    }

    private function refuseTakenTitle(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        $courseId = $this->target()->curriculumCourse?->course_id;
        $taken = $courseId !== null
            && QuestionBank::where('course_id', (string) $courseId)
                ->where('topic', trim((string) $this->input('title')))
                ->exists();

        if ($taken) {
            $validator->errors()->add('title', 'This course already holds a bank with that title.');
        }
    }
}
