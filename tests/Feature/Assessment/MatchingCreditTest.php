<?php

namespace Tests\Feature\Assessment;

use App\Models\AssessmentItem;
use App\Models\AssessmentScore;
use App\Models\AttemptQuestion;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\ExaminationResponse;
use App\Models\ExamSlot;
use App\Models\QuestionVersion;
use Brick\Math\BigDecimal;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\BuildsCbtDesk;

/**
 * What a matching script earns and what its paper may show. The answer column is always shuffled by the
 * sitting, so the drawn order belongs to the attempt: handed out once, frozen for every reload, and never
 * readable as the accepted pairing.
 */
class MatchingCreditTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_matching_uses_opaque_independent_ids_and_awards_exact_partial_credit(): void
    {
        [$attempt, $question, $version] = $this->matchingAttempt([
            'Paris' => 'France',
            'Berlin' => 'Germany',
            'Madrid' => 'Spain',
            'Rome' => 'Italy',
        ]);
        $matching = $version->marking_key['matching'];
        $left = $matching['left'];
        $right = $matching['right'];
        $this->assertNotSame(['left-1', 'left-2', 'left-3', 'left-4'], array_column($left, 'id'));
        $this->assertEmpty(array_intersect(array_column($left, 'id'), array_column($right, 'id')));
        $this->assertEqualsCanonicalizing(array_column($right, 'id'), $question->option_order['right']);
        $this->get("/attempts/$attempt->id")->assertInertia(fn (Page $page) => $page
            ->where('questions.0.kind', 'matching')
            ->where('questions.0.matching.right.0.id', $question->option_order['right'][0])
            ->missing('questions.0.matching.pairs')
            ->missing('questions.0.marking_key'));

        $save = "/attempts/$attempt->id/answers/$question->id";
        $this->as($this->member->student->user)->putJson($save, [
            'revision' => 0,
            'answer' => [$left[0]['id'] => $right[0]['id'], $left[1]['id'] => $right[0]['id']],
        ])->assertUnprocessable();
        $this->assertSame(0, ExaminationResponse::count());
        $used = [
            $matching['pairs'][$left[0]['id']],
            $matching['pairs'][$left[1]['id']],
            $matching['pairs'][$left[2]['id']],
        ];
        $wrong = collect($right)->pluck('id')->first(fn (string $id): bool => ! in_array($id, $used, true));
        $answer = [
            $left[0]['id'] => $matching['pairs'][$left[0]['id']],
            $left[1]['id'] => $matching['pairs'][$left[1]['id']],
            $left[2]['id'] => $wrong,
        ];
        $this->putJson($save, ['revision' => 0, 'answer' => $answer])->assertOk()->assertJsonPath('revision', 1);
        $this->assertEquals(['value' => $answer], ExaminationResponse::sole()->answer);
        $this->post("/attempts/$attempt->id/finish")->assertRedirect();
        $this->assertTrue(BigDecimal::of($question->fresh()->awarded_points)->isEqualTo(5));
        $this->assertTrue(BigDecimal::of(AssessmentScore::sole()->points)->isEqualTo(5));
        $this->get("/attempts/$attempt->id")->assertInertia(fn (Page $page) => $page
            ->where('questions.0.value', fn ($map) => $map->all() == $answer)
            ->where('questions.0.revision', 1));
    }

    /**
     * The answer column is drawn once for the attempt. Two reloads hand back the same order, that order is
     * still the recorded one, and nothing in the paper reads as the accepted pairing: neither its position
     * down the column, nor any key the response carries.
     */
    public function test_shuffled_matching_order_is_frozen_across_reloads(): void
    {
        $pairs = [];
        foreach (range(1, 20) as $number) {
            $pairs['Capital '.$number] = 'Country '.$number;
        }
        [$attempt, $question, $version] = $this->matchingAttempt($pairs);
        $matching = $version->marking_key['matching'];
        $order = $question->option_order;
        $this->assertEqualsCanonicalizing(array_values($matching['pairs']), $order['right']);

        $giveaway = array_map(fn (string $item): string => $matching['pairs'][$item], $order['left']);
        $this->assertNotSame($giveaway, $order['right']);

        $this->as($this->member->student->user);
        $column = '/attempts/'.$attempt->id;
        $first = $this->get($column)->assertOk()->inertiaProps('questions.0.matching.right');
        $second = $this->get($column)->assertOk()->inertiaProps('questions.0.matching.right');
        $this->assertSame($order['right'], array_column($second, 'id'));
        $this->assertSame($first, $second);
        $this->assertSame($order, $question->fresh()->option_order);
        foreach ($second as $choice) {
            $this->assertSame(['id', 'label'], array_keys($choice));
        }

        $this->get($column)->assertInertia(fn (Page $page) => $page
            ->where('questions.0.matching.right.0.id', $order['right'][0])
            ->where('questions.0.matching.right.1.id', $order['right'][1])
            ->missing('questions.0.matching.pairs')
            ->missing('questions.0.marking_key'));
    }

    /**
     * The smallest paper the authoring door accepts is a two-pair question, and a fresh shuffle of two
     * answers lands in the read-down-the-terms order half the time. The sitting turns such a column along,
     * so even the shortest paper is never handed out.
     */
    public function test_a_two_pair_paper_is_not_served_in_the_answer_order(): void
    {
        [, $question, $version] = $this->matchingAttempt(['Paris' => 'France', 'Berlin' => 'Germany']);
        $matching = $version->marking_key['matching'];
        $giveaway = array_map(fn (string $item): string => $matching['pairs'][$item], $question->option_order['left']);

        $this->assertNotSame($giveaway, $question->option_order['right']);
    }

    public function test_matching_partial_credit_rounds_to_eight_decimal_places(): void
    {
        [$attempt, $question, $version] = $this->matchingAttempt([
            'One' => 'First',
            'Two' => 'Second',
            'Three' => 'Third',
        ]);
        $matching = $version->marking_key['matching'];
        $answer = [
            $matching['left'][0]['id'] => $matching['pairs'][$matching['left'][0]['id']],
            $matching['left'][1]['id'] => $matching['pairs'][$matching['left'][1]['id']],
        ];

        $this->as($this->member->student->user)->putJson("/attempts/$attempt->id/answers/$question->id", [
            'revision' => 0,
            'answer' => $answer,
        ])->assertOk();
        $this->post("/attempts/$attempt->id/finish")->assertRedirect();
        $this->assertSame('6.66666667', (string) $question->fresh()->awarded_points);
        $this->assertSame('6.66666667', (string) AssessmentScore::sole()->points);
    }

    /**
     * A matching sitting whose paper the bank draw composes, with an enrolled candidate: the attempt, the
     * question it carries and the version it drew. The bank holds exactly this one question, so the draw gives
     * the sitting a single slot carrying the whole item maximum, which keeps each pair's share exact.
     *
     * @param  array<string, string>  $pairs  Each item against its correct match, in the author's order.
     * @return array{0: ExaminationAttempt, 1: AttemptQuestion, 2: QuestionVersion}
     */
    private function matchingAttempt(array $pairs): array
    {
        $this->setupItems(['exam']);
        $item = AssessmentItem::sole();
        $rows = [];
        foreach ($pairs as $left => $right) {
            $rows[] = ['left' => $left, 'right' => $right];
        }

        $this->as($this->marker)->post('/lecturer/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Matching',
            'kind' => 'matching',
            'prompt' => 'Match each item',
            'matching' => $rows,
        ])->assertRedirect();
        $version = QuestionVersion::sole();
        $this->as($this->marker)
            ->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$version->question->bank_id], $item->title))
            ->assertSessionHasNoErrors();
        $exam = Examination::sole();
        $this->assertSame($version->question->bank_id, ExamSlot::where('exam_id', $exam->id)->sole()->draw_from_bank_id);
        $this->as($this->member->student->user)->post("/examinations/$exam->id/start")->assertRedirect();
        $attempt = ExaminationAttempt::sole();
        $question = AttemptQuestion::sole();
        $this->assertSame($version->id, $question->version_id);

        return [$attempt, $question, $version];
    }
}
