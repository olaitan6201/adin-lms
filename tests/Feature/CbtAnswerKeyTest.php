<?php

namespace Tests\Feature;

use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;
use Tests\Support\StoredJson;

/**
 * The answer sections the remaining kinds keep: matching rows as the key, and the marking guide and its
 * key points that the four hand-marked kinds carry in place of any accepted answer.
 */
class CbtAnswerKeyTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_matching_rows_are_the_key_and_the_drawer_hands_the_same_rows_back(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Pairs',
            'kind' => 'matching',
            'prompt' => 'Put each capital with its country.',
            'matching' => [
                ['left' => 'Paris', 'right' => 'France'],
                ['left' => 'Berlin', 'right' => 'Germany'],
                ['left' => 'Rome', 'right' => 'Italy'],
            ],
        ])->assertSessionHasNoErrors();

        $version = QuestionVersion::sole();
        $this->assertSame([], $version->options);
        $this->assertSame([], $version->marking_key['accepted']);
        $this->assertSame(
            ['Paris' => 'France', 'Berlin' => 'Germany', 'Rome' => 'Italy'],
            $this->keyedPairs($version->marking_key['matching']),
        );
        $drawer = $this->as($this->officer)
            ->getJson('/admin/cbt/banks/'.$version->question->bank_id)
            ->assertOk()
            ->assertJsonPath('questions.0.kind', 'matching')
            ->assertJsonPath('questions.0.values.matching', [
                ['left' => 'Paris', 'right' => 'France'],
                ['left' => 'Berlin', 'right' => 'Germany'],
                ['left' => 'Rome', 'right' => 'Italy'],
            ])
            ->json();
        $this->assertArrayNotHasKey('marking_key', $drawer['questions'][0]['values']);
    }

    public function test_a_matching_row_missing_either_side_or_repeating_one_is_refused(): void
    {
        $refuse = function (array $rows, string $field): void {
            $this->as($this->officer)->post('/admin/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Pairs',
                'kind' => 'matching',
                'prompt' => 'Put each capital with its country.',
                'matching' => $rows,
            ])->assertSessionHasErrors($field);
        };

        $refuse([['left' => 'Paris', 'right' => 'France'], ['left' => 'Berlin', 'right' => '']], 'matching.1.right');
        $refuse([['left' => 'Paris', 'right' => 'France'], ['left' => 'Paris', 'right' => 'Germany']], 'matching');
        $refuse([['left' => 'Paris', 'right' => 'France'], ['left' => 'Berlin', 'right' => 'France']], 'matching');
        $this->assertSame(0, QuestionVersion::count());
        $this->assertSame(0, QuestionBank::count());
    }

    public function test_matching_outside_the_two_to_twenty_band_is_refused_by_the_request(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Pairs',
            'kind' => 'matching',
            'prompt' => 'Put each capital with its country.',
            'matching' => [['left' => 'Paris', 'right' => 'France']],
        ])->assertSessionHasErrors('matching');

        $rows = [];
        foreach (range(1, 21) as $number) {
            $rows[] = ['left' => 'Item '.$number, 'right' => 'Match '.$number];
        }
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Pairs',
            'kind' => 'matching',
            'prompt' => 'Put each capital with its country.',
            'matching' => $rows,
        ])->assertSessionHasErrors('matching');
        $this->assertSame(0, QuestionVersion::count());
    }

    public function test_a_hand_marked_kind_needs_no_options_answer_gaps_or_pairs_and_keeps_its_guide(): void
    {
        foreach (['short_answer', 'essay', 'programming', 'practical'] as $kind) {
            $this->as($this->officer)->post('/admin/cbt/questions', [
                'course' => $this->offering->curriculumCourse->course_id,
                'topic' => 'Written work',
                'kind' => $kind,
                'prompt' => 'Answer in the '.ucfirst($kind).' style.',
                'guide' => "Two marks for the definition.\nTwo marks for one worked example.",
                'keywords' => ['definition', 'example'],
            ])->assertSessionHasNoErrors();
        }

        $this->assertSame(1, QuestionBank::count());
        $this->assertSame(4, QuestionVersion::count());
        $version = QuestionVersion::where('kind', 'programming')->sole();
        $this->assertSame([], $version->options);
        $this->assertSame(
            StoredJson::ordered([
                'accepted' => [],
                'guide' => "Two marks for the definition.\nTwo marks for one worked example.",
                'keywords' => ['definition', 'example'],
            ]),
            StoredJson::ordered($version->marking_key),
        );
        $this->as($this->officer)->getJson('/admin/cbt/banks/'.$version->question->bank_id)
            ->assertOk()
            ->assertJsonPath('questions.0.values.accepted', '')
            ->assertJsonPath('questions.0.values.options', [])
            ->assertJsonPath('questions.0.values.gaps', [])
            ->assertJsonPath('questions.0.values.keywords', ['definition', 'example']);
    }

    public function test_a_guide_over_five_thousand_characters_or_twenty_one_key_points_is_refused(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'essay',
            'prompt' => 'Discuss the causes.',
            'guide' => str_repeat('a', 5001),
        ])->assertSessionHasErrors('guide');

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'essay',
            'prompt' => 'Discuss the causes.',
            'keywords' => range(1, 21),
        ])->assertSessionHasErrors('keywords');

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'essay',
            'prompt' => 'Discuss the causes.',
            'keywords' => ['fine', str_repeat('k', 192)],
        ])->assertSessionHasErrors('keywords.1');

        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'essay',
            'prompt' => 'Discuss the causes.',
            'guide' => str_repeat('a', 5000),
            'keywords' => ['definition'],
        ])->assertSessionHasNoErrors();
        $this->assertSame(1, QuestionVersion::count());
    }

    public function test_a_repeated_or_blank_key_point_is_refused_by_the_service_that_stores_it(): void
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'short_answer',
            'prompt' => 'Name the process.',
            'keywords' => ['diffusion', ' diffusion'],
        ])->assertSessionHasErrors('keywords');
        $this->assertStringContainsString(
            'Two keyword entries read the same.',
            session('errors')->first('keywords'),
        );
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written work',
            'kind' => 'short_answer',
            'prompt' => 'Name the process.',
            'keywords' => ['', 'osmosis'],
        ])->assertSessionHasErrors('keywords.0');
        $this->assertSame(0, QuestionVersion::count());
    }

    /**
     * The answer key as the author wrote it: each item label against the match its pair points at.
     *
     * @param  array{left: list<array{id: string, label: string}>, right: list<array{id: string, label: string}>, pairs: array<string, string>}  $matching
     * @return array<string, string>
     */
    private function keyedPairs(array $matching): array
    {
        $left = array_column($matching['left'], 'label', 'id');
        $right = array_column($matching['right'], 'label', 'id');
        $key = [];
        foreach ($matching['left'] as $item) {
            $id = $item['id'];
            $key[$left[$id]] = $right[$matching['pairs'][$id]];
        }

        return $key;
    }
}
