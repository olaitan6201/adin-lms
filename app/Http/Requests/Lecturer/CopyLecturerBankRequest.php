<?php

namespace App\Http\Requests\Lecturer;

use App\Models\Course;
use App\Models\Question;
use App\Models\QuestionBank;
use App\Services\Lecturer\LecturerCbtScope;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

/**
 * Opening a bank on the questions of one the lecturer already holds, which is the New bank door's way of
 * avoiding a rewrite. Both records come from a desk lookup, so no identifier is typed from memory and the
 * server revalidates each one. Whether this lecturer teaches either course is ownership, answered by the
 * controller; what the copy can actually produce is a data question, answered here.
 */
final class CopyLecturerBankRequest extends FormRequest
{
    private ?QuestionBank $source = null;

    private ?Course $target = null;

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

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'from_bank' => ['required', 'uuid', 'exists:question_banks,id'],
            'course' => ['required', 'uuid', 'exists:courses,id'],
            'title' => ['required', 'string', 'max:191'],
        ];
    }

    /** @return list<callable> */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->refuseOtherCourse($validator);
            },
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

    /** The course that receives the copy; the `exists` rule proved it resolves. */
    public function target(): Course
    {
        return $this->foundCourse() ?? abort(404);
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

    /** The named course when the payload names one that exists. */
    private function foundCourse(): ?Course
    {
        $id = $this->input('course');

        return $this->target ??= is_string($id) ? Course::find($id) : null;
    }

    /**
     * A bank of another course is another lecturer's paper, and the door that opens a bank is scoped to the
     * course it is writing.
     */
    private function refuseOtherCourse(Validator $validator): void
    {
        if ($validator->errors()->isNotEmpty()) {
            return;
        }

        if ((string) $this->source()->course_id !== (string) $this->target()->id) {
            $validator->errors()->add(
                'from_bank',
                'Copy a bank from the same course, so the questions belong to what you are teaching.',
            );
        }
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

        $taken = QuestionBank::where('course_id', $this->target()->id)
            ->where('topic', trim((string) $this->input('title')))
            ->exists();

        if ($taken) {
            $validator->errors()->add('title', 'This course already holds a bank with that title.');
        }
    }
}
