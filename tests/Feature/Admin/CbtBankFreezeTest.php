<?php

namespace Tests\Feature\Admin;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\Question;
use App\Models\QuestionVersion;
use Illuminate\Routing\Route as Endpoint;
use Illuminate\Support\Facades\Route;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The examination officer's side of the rule that a question bank a scheduled sitting answers for stops
 * being writable: every authoring door refuses, the desk publishes the freeze, and no door lifts it.
 */
class CbtBankFreezeTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_frozen_bank_refuses_every_officer_authoring_door(): void
    {
        $frozen = $this->frozenBank();

        $this->as($this->officer)->put("/admin/cbt/questions/{$frozen->version->question_id}", $this->revision('Revised on a frozen bank'))
            ->assertSessionHasErrors('topic');
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            ...$this->revision('Added by topic into a frozen bank'),
        ])->assertSessionHasErrors('topic');
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'bank' => $frozen->bank->id,
            ...$this->revision('Added by bank into a frozen bank'),
        ])->assertSessionHasErrors('topic');

        $this->assertSame(1, Question::count());
        $this->assertSame(1, QuestionVersion::count());
        $this->assertSame(1, Examination::count());
        $this->assertSame('Original prompt', $frozen->version->fresh()->prompt);
    }

    /** The scheduling door cannot grow a bank on either desk: a payload that carries question rows is refused outright. */
    public function test_the_scheduling_door_refuses_payloads_that_author_their_own_rows(): void
    {
        $frozen = $this->frozenBank();
        $blueprint = AssessmentItem::forceCreate([
            'gradebook_id' => $frozen->item->gradebook_id,
            'title' => 'Resit',
            'kind' => ItemKind::Exam,
            'weight_percent' => '0',
            'maximum_score' => '10',
        ]);

        $this->as($this->officer)->post('/admin/cbt/examinations', $this->bankedSitting($blueprint->id, [$frozen->bank->id], 'Resit') + [
            'questions' => [['topic' => 'Basics', 'points' => '10', ...$this->revision('Authored at scheduling')]],
        ])->assertSessionHasErrors('questions');

        $this->as($this->officer)->post('/admin/cbt/examinations', $this->bankedSitting($blueprint->id, [$frozen->bank->id], 'Resit') + [
            'slots' => [['points' => '10', 'bank' => $frozen->bank->id]],
        ])->assertSessionHasErrors('slots');

        $this->assertSame(1, Examination::count());
        $this->assertSame(1, Question::count());
        $this->assertSame(1, QuestionVersion::count());
        $this->assertSame('Original prompt', $frozen->version->fresh()->prompt);
    }

    public function test_the_desk_publishes_the_freeze_and_withdraws_the_revise_address(): void
    {
        $frozen = $this->frozenBank();

        $this->as($this->officer)->get('/admin/cbt')
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('banks.0.sittings', 1));

        $detail = $this->as($this->officer)->getJson("/admin/cbt/banks/{$frozen->bank->id}")
            ->assertOk()
            ->assertJsonPath('topic', 'Basics')
            ->assertJsonPath('sittings', 1)
            ->json();

        $this->assertNull($detail['questions'][0]['values']);
        $this->assertNull($detail['questions'][0]['update']);
    }

    public function test_no_desk_route_unfreezes_or_deletes_a_bank_or_its_questions(): void
    {
        $doors = collect(Route::getRoutes())
            ->filter(fn (Endpoint $door): bool => str_contains($door->uri(), 'cbt/banks') || str_contains($door->uri(), 'cbt/questions'))
            ->reject(fn (Endpoint $door): bool => in_array('GET', $door->methods(), true))
            ->map(fn (Endpoint $door): string => $door->methods()[0].' '.$door->uri())
            ->sort()
            ->values()
            ->all();

        $this->assertSame([
            'POST admin/cbt/banks/copy',
            'POST admin/cbt/questions',
            'POST lecturer/cbt/banks/copy',
            'POST lecturer/cbt/questions',
            'PUT admin/cbt/questions/{question}',
            'PUT lecturer/cbt/questions/{question}',
        ], $doors);
    }

    /** A bank a sitting answers for, frozen through the lecturer's own door so the write under test is never the sitting that closed it. */
    private function frozenBank(): object
    {
        $version = $this->authorQuestion();
        $item = $this->examItem();
        $this->scheduleThroughLecturer($item);

        return (object) ['version' => $version, 'bank' => $version->question->bank, 'item' => $item];
    }
}
