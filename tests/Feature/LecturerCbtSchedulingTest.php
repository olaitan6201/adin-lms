<?php

namespace Tests\Feature;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExamSlot;
use App\Models\Gradebook;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use Tests\Feature\Assessment\AssessmentCase;
use Tests\Support\BuildsCbtDesk;

/**
 * The lecturer scheduling door as the redesigned drawer posts it: the course's banks and a window, with no
 * attempt count, no question list and no hand-weighted paper. The stored sitting shows what the desk refused
 * to ask for.
 */
class LecturerCbtSchedulingTest extends AssessmentCase
{
    use BuildsCbtDesk;

    public function test_a_sitting_stores_one_attempt_the_two_shuffles_and_the_sent_window(): void
    {
        $bank = $this->authorQuestion()->question->bank;
        $item = $this->examItem();

        $this->as($this->marker)->post('/lecturer/cbt/examinations', [
            'item' => $item->id,
            'title' => 'Mid-term, rescheduled',
            'opens_at' => '2026-03-01T10:00:00+01:00',
            'closes_at' => '2026-03-01T12:00:00+01:00',
            'duration_seconds' => 5400,
            'shuffle_choices' => true,
            'shuffle_questions' => true,
            'banks' => [$bank->id],
        ])->assertSessionHasNoErrors()->assertRedirect('/lecturer/cbt');

        $exam = Examination::sole();
        $this->assertSame('2026-03-01 09:00:00', $exam->opens_at->toDateTimeString());
        $this->assertSame('2026-03-01 11:00:00', $exam->closes_at->toDateTimeString());
        $this->assertSame(5400, (int) $exam->duration_seconds);
        $this->assertSame(1, (int) $exam->max_attempts);
        $this->assertTrue((bool) $exam->shuffle_options);
        $this->assertTrue((bool) $exam->shuffle_questions);
        $this->assertSame('Mid-term, rescheduled', $exam->item->fresh()->title);
        $this->assertSame([$bank->id], ExamSlot::where('exam_id', $exam->id)->pluck('draw_from_bank_id')->unique()->all());
        $this->assertSame(
            'examinations:'.$exam->id,
            AuditLog::where('action', 'examination.scheduled')->sole()->subject_key,
        );
    }

    public function test_the_officer_desk_payload_is_refused_at_the_lecturer_door(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();
        $version = QuestionVersion::sole()->id;
        $refused = [
            'max_attempts' => 3,
            'questions' => [$this->revision('Authored at scheduling')],
            'slots' => [['points' => '10']],
            'draws' => [['bank_id' => QuestionBank::sole()->id, 'points' => '10']],
            'selections' => [['version_id' => $version, 'points' => '10']],
        ];

        foreach ($refused as $field => $value) {
            $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id) + [$field => $value])
                ->assertStatus(422)
                ->assertJsonValidationErrors($field);
        }

        $this->assertSame(0, Examination::count());
    }

    public function test_the_window_the_length_and_the_bank_list_are_revalidated_on_the_server(): void
    {
        $bank = $this->authorQuestion()->question->bank;
        $item = $this->examItem();

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'closes_at' => '2020-01-01T10:00:00+01:00',
        ] + $this->bankedSitting($item->id, [$bank->id]))->assertStatus(422)->assertJsonValidationErrors('closes_at');
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'duration_seconds' => 0,
        ] + $this->bankedSitting($item->id))->assertStatus(422)->assertJsonValidationErrors('duration_seconds');
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'duration_seconds' => 86401,
        ] + $this->bankedSitting($item->id))->assertStatus(422)->assertJsonValidationErrors('duration_seconds');
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id, []))
            ->assertStatus(422)
            ->assertJsonValidationErrors('banks');
        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', [
            'banks' => [QuestionBank::sole()->id, QuestionBank::sole()->id],
        ] + $this->bankedSitting($item->id))->assertStatus(422)->assertJsonValidationErrors('banks.0');

        $this->assertSame(0, Examination::count());
    }

    public function test_only_a_course_bank_holding_questions_can_fill_a_sitting(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();
        $barren = QuestionBank::forceCreate([
            'course_id' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Written next term',
        ]);

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$outside->bank->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('banks');
        $this->assertSame(0, Examination::where('item_id', $item->id)->count());

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$barren->id]))
            ->assertStatus(422)
            ->assertJsonValidationErrors('banks');
        $this->assertSame(0, Examination::where('item_id', $item->id)->count());
    }

    public function test_an_item_the_desk_may_not_open_is_answered_as_absent_or_taken(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();
        $outside = $this->outsideTheDesk();
        $lab = AssessmentItem::forceCreate([
            'gradebook_id' => Gradebook::where('offering_id', $this->offering->id)->sole()->id,
            'title' => 'Lab work',
            'kind' => ItemKind::Assignment,
            'weight_percent' => '0',
            'maximum_score' => '10',
        ]);

        $this->as($this->marker)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($outside->item->id, [$outside->bank->id]))
            ->assertNotFound();
        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->bankedSitting($lab->id))
            ->assertSessionHasErrors('item');
        $this->assertSame(0, Examination::whereIn('item_id', [$item->id, $lab->id])->count());

        $this->scheduleThroughLecturer($item);
        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->bankedSitting($item->id, [$outside->bank->id]))
            ->assertSessionHasErrors('item');
        $this->assertSame(1, Examination::where('item_id', $item->id)->count());
    }

    public function test_a_lecturer_who_does_not_hold_the_desk_is_answered_at_the_gate(): void
    {
        $this->authorQuestion();
        $item = $this->examItem();

        $this->as($this->officer)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id))->assertForbidden();
        $this->as($this->member->student->user)->postJson('/lecturer/cbt/examinations', $this->bankedSitting($item->id))
            ->assertForbidden();
        $this->assertSame(0, Examination::count());
    }
}
