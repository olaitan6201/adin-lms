<?php

namespace Tests\Feature;

use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * Fill-the-gap authoring: the markers the question text declares, and the accepted-answer lists that have to
 * line up with them one for one.
 */
class CbtGapFillTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_gap_fill_question_stores_one_accepted_list_per_marker_in_prompt_order(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Gaps',
            'kind' => 'gap_fill',
            'prompt' => 'The {{a}} gland releases {{b}} when blood sugar falls.',
            'gaps' => [['insulin'], ['glucagon', 'glucose']],
        ])->assertSessionHasNoErrors();

        $version = QuestionVersion::sole();
        $this->assertSame([], $version->options);
        $this->assertSame(
            [
                ['slot' => 'a', 'accepted' => ['insulin']],
                ['slot' => 'b', 'accepted' => ['glucagon', 'glucose']],
            ],
            $version->marking_key['gaps'],
        );
        $this->assertSame('', $version->marking_key['guide']);
        $this->assertArrayNotHasKey('accepted', $version->marking_key);
        $this->as($this->officer)->getJson('/admin/cbt/banks/'.$version->question->bank_id)
            ->assertOk()
            ->assertJsonPath('questions.0.values.gaps', [['insulin'], ['glucagon', 'glucose']]);
    }

    public function test_a_prompt_without_a_usable_marker_is_refused_with_the_sentence_that_names_the_fix(): void
    {
        $refuse = function (string $prompt, string $sentence): void {
            $this->as($this->officer)->post('/admin/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Gaps',
                'kind' => 'gap_fill',
                'prompt' => $prompt,
                'gaps' => [['insulin']],
            ])->assertSessionHasErrors('prompt');
            $this->assertStringContainsString(
                $sentence,
                session('errors')->first('prompt'),
            );
        };

        $refuse('The pancreas releases a hormone.', 'Mark each gap in the question as {{a}}, {{b}}, …');
        $refuse('The {{a}} gland releases {{c}}.', 'Number the gaps consecutively from {{a}}.');
        $refuse('The {{a}} gland releases {{a}}.', 'Give every gap its own marker.');
        $refuse('The {{A}} gland releases insulin.', 'Write each gap marker as {{a}}, {{b}}, … with one lowercase letter.');
        $refuse('The {{a}} gland makes {{z}}.', 'Number the gaps consecutively from {{a}}.');
        $refuse('Gaps {{a}}{{b}}{{c}}{{d}}{{e}}{{f}}{{g}}{{h}}{{i}}{{j}}{{k}}.', 'A question carries at most ten gaps.');
        $this->assertSame(0, QuestionVersion::count());
        $this->assertSame(0, QuestionBank::count());
    }

    public function test_the_lists_have_to_answer_every_marker_and_carry_one_to_ten_short_entries(): void
    {
        $post = function (array $gaps): TestResponse {
            return $this->as($this->officer)->post('/admin/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Gaps',
                'kind' => 'gap_fill',
                'prompt' => 'The {{a}} gland releases {{b}}.',
                'gaps' => $gaps,
            ]);
        };

        $post([['insulin']])->assertSessionHasErrors('gaps');
        $this->assertStringContainsString(
            'Give accepted answers for every gap in the question.',
            session('errors')->first('gaps'),
        );
        $post([['insulin'], ['glucagon', 'x']])->assertSessionHasNoErrors();
        $post([[], ['glucagon']])->assertSessionHasErrors('gaps.0');
        $post([[str_repeat('a', 192)], ['glucagon']])->assertSessionHasErrors('gaps.0.0');
        $post(array_fill(0, 11, ['glucagon']))->assertSessionHasErrors('gaps');
        $post([array_map(fn (int $n): string => 'word'.$n, range(1, 11)), ['glucagon']])
            ->assertSessionHasErrors('gaps.0');
        $post([[''], ['glucagon']])->assertSessionHasErrors('gaps.0.0');
        $this->assertSame(1, QuestionVersion::count());
    }

    public function test_a_gap_fill_question_carries_a_guide_and_key_points_alongside_its_lists(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Gaps',
            'kind' => 'gap_fill',
            'prompt' => 'The {{a}} gland releases {{b}}.',
            'gaps' => [['pancreas'], ['insulin']],
            'guide' => 'One mark each.',
            'keywords' => ['endocrine'],
        ])->assertSessionHasNoErrors();

        $this->assertSame(
            [
                'gaps' => [
                    ['slot' => 'a', 'accepted' => ['pancreas']],
                    ['slot' => 'b', 'accepted' => ['insulin']],
                ],
                'guide' => 'One mark each.',
                'keywords' => ['endocrine'],
            ],
            QuestionVersion::sole()->marking_key,
        );
    }
}
