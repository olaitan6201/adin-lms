<?php

namespace App\Http\Requests\Assessment;

use App\Models\Course;
use App\Models\Question;
use App\Models\QuestionBank;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;
use Illuminate\Validation\Validator;

/**
 * Opening a bank on the questions of one the desk already holds, which is the New bank door's way of
 * avoiding a rewrite. Both records come from a desk lookup, so no identifier is typed from memory and the
 * server revalidates each one. Whether the caller may reach either course is authority, answered by each
 * desk's own subclass; what the copy can actually produce is a data question, answered here.
 */
abstract class CopyBankRequest extends FormRequest
{
    private ?QuestionBank $source = null;

    private ?Course $target = null;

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
     * rule's to answer for, so this stays a lookup rather than a failure. Each desk's authority check reads
     * the same memoised record the copy is about to use.
     *
     * The shape is checked before the query because authority is settled ahead of validation, and a server
     * database types this column: PostgreSQL answers a malformed identifier with a failed statement rather
     * than a missing row, so the door would 500 where its `uuid` rule means to answer 422.
     */
    protected function foundSource(): ?QuestionBank
    {
        $id = $this->input('from_bank');

        return $this->source ??= is_string($id) && Str::isUuid($id) ? QuestionBank::find($id) : null;
    }

    /** The named course when the payload names one that exists, read by the same rule as the source. */
    private function foundCourse(): ?Course
    {
        $id = $this->input('course');

        return $this->target ??= is_string($id) && Str::isUuid($id) ? Course::find($id) : null;
    }

    /**
     * A bank of another course holds another course's paper, and the door that opens a bank is scoped to the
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
                'Copy a bank from the same course, so the questions belong to this course.',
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
