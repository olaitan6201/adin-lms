<?php

namespace App\Http\Requests\Assessment;

use App\Enums\Assessment\QuestionKind;
use App\Services\Assessment\PrivateFigures;
use Illuminate\Validation\Rule;

/**
 * The CBT authoring payload shape, shared by the desk Form Requests and the examination-setup rows.
 *
 * Rules that need two fields at once — the accepted answer inside the choices, the gap lists against the
 * markers in the prompt — belong to QuestionDefinition, which sees one row at a time and can name the
 * kind it is reading. This trait only says what a well-formed value looks like.
 */
trait QuestionPayload
{
    /**
     * Shorten every figure URL in the rich-text fields before the length limits measure them.
     *
     * The editor is handed signed URLs and posts its text back, so the payload arrives with a long signed
     * path that no version column ever stores. Canonicalising here keeps the ceiling, the counter and the
     * stored row all reading the same short `/cbt/figures/{id}`.
     */
    protected function prepareForValidation(): void
    {
        $this->merge($this->canonicalFigures($this->only(['prompt', 'guide'])));
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    protected function canonicalFigures(array $payload): array
    {
        $figures = app(PrivateFigures::class);

        foreach (['prompt', 'guide'] as $field) {
            if (isset($payload[$field]) && is_string($payload[$field])) {
                $payload[$field] = $figures->canonical($payload[$field]);
            }
        }

        return $payload;
    }

    /**
     * @param  string  $prefix  'questions.*.' for the nested examination-setup rows, '' for a desk payload.
     * @return array<string, mixed>
     */
    protected function payloadRules(string $prefix = ''): array
    {
        return [
            $prefix.'kind' => ['required', Rule::enum(QuestionKind::class)],
            $prefix.'prompt' => ['required', 'string', 'max:12000'],
            $prefix.'options' => ['nullable', 'array', 'min:2', 'max:10'],
            $prefix.'options.*' => ['required', 'string', 'max:191'],
            $prefix.'accepted' => ['nullable', 'string', 'max:191'],
            $prefix.'gaps' => ['nullable', 'array', 'min:1', 'max:10'],
            $prefix.'gaps.*' => ['required', 'array', 'min:1', 'max:10'],
            $prefix.'gaps.*.*' => ['required', 'string', 'max:191'],
            $prefix.'matching' => ['nullable', 'array', 'min:2', 'max:20'],
            $prefix.'matching.*' => ['required', 'array'],
            $prefix.'matching.*.left' => ['required', 'string', 'max:191'],
            $prefix.'matching.*.right' => ['required', 'string', 'max:191'],
            $prefix.'guide' => ['nullable', 'string', 'max:5000'],
            $prefix.'keywords' => ['nullable', 'array', 'max:20'],
            $prefix.'keywords.*' => ['required', 'string', 'max:191'],
        ];
    }

    /**
     * Where a new question is filed: either a new bank named by (course, topic), or one existing bank.
     * Once a bank is chosen the course and topic it carries are settled, so they only become optional.
     * A revision never renames or leaves a bank, so the update requests never merge these rules in.
     *
     * @return array<string, mixed>
     */
    protected function targetRules(bool $course = true): array
    {
        $intoBank = $this->filled('bank');

        return [
            'bank' => ['nullable', 'uuid', Rule::exists('question_banks', 'id')],
            'topic' => [...($intoBank ? ['nullable'] : ['required']), 'string', 'max:191'],
            'course' => [
                ...($course && ! $intoBank ? ['required'] : ['nullable']),
                'uuid',
                Rule::exists('courses', 'id'),
            ],
        ];
    }

    /**
     * What each refusal says to the person authoring the question, in the desk's own words rather than
     * the framework's. The nested examination-setup rows read the same sentences, so both key shapes are
     * offered and Laravel keeps whichever one a request actually validated.
     *
     * @return array<string, string>
     */
    protected function payloadMessages(string $prefix = ''): array
    {
        return [
            $prefix.'kind.required' => 'Choose the type of question.',
            $prefix.'kind.enum' => 'Choose the type of question.',
            $prefix.'prompt.required' => 'Write the question the candidate will see.',
            $prefix.'prompt.max' => 'A question is up to :max characters. Pictures and formatting count towards this.',
            $prefix.'options.min' => 'A multiple-choice question needs at least two options.',
            $prefix.'options.max' => 'A multiple-choice question takes at most :max options. Remove one.',
            $prefix.'options.*.required' => 'An option cannot be empty.',
            $prefix.'options.*.max' => 'An option is up to :max characters.',
            $prefix.'gaps.min' => 'Every gap in the question needs its own list of accepted answers.',
            $prefix.'gaps.max' => 'A question takes at most :max gaps. Remove one.',
            $prefix.'gaps.*.min' => 'Each gap needs at least one accepted answer.',
            $prefix.'gaps.*.max' => 'A gap takes at most :max accepted answers. Remove one.',
            $prefix.'gaps.*.*.required' => 'An accepted answer cannot be empty.',
            $prefix.'gaps.*.*.max' => 'An accepted answer is up to :max characters.',
            $prefix.'matching.min' => 'A matching question needs at least two pairs.',
            $prefix.'matching.max' => 'A matching question takes at most :max pairs. Remove one.',
            $prefix.'matching.*.left.required' => 'Every pair needs its item and its correct match.',
            $prefix.'matching.*.right.required' => 'Every pair needs its item and its correct match.',
            $prefix.'matching.*.left.max' => 'A matching word is up to :max characters.',
            $prefix.'matching.*.right.max' => 'A matching word is up to :max characters.',
            $prefix.'guide.max' => 'A marking guide is up to :max characters.',
            $prefix.'keywords.max' => 'Twenty key points is plenty. Remove one.',
            $prefix.'keywords.*.required' => 'A key point cannot be empty.',
            $prefix.'keywords.*.max' => 'A key point is up to :max characters.',
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return $this->payloadMessages() + $this->payloadMessages('questions.*.') + [
            'topic.required' => 'Give the bank a topic.',
            'topic.max' => 'A topic name is up to :max characters.',
            'course.required' => 'Choose the course this question belongs to.',
            'course.exists' => 'Choose the course this question belongs to.',
            'bank.exists' => 'Choose the bank this question belongs to.',
            'bank.uuid' => 'Choose the bank this question belongs to.',
        ];
    }
}
