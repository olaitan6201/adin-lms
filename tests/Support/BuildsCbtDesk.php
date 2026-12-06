<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Assessment\RoundingRule;
use App\Models\AssessmentItem;
use App\Models\CurriculumCourse;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\QuestionBank;
use App\Models\QuestionVersion;
use App\Models\TeachingAllocation;
use App\Models\User;

/**
 * The question, examination item and sitting payload the admin CBT desk authors and reads, plus the
 * lecturer desk's out-of-scope record.
 * Use inside a class that extends Tests\Feature\Assessment\AssessmentCase, which supplies
 * the taught offering and the officer, marker and member actors.
 */
trait BuildsCbtDesk
{
    private function authorQuestion(): QuestionVersion
    {
        $this->as($this->officer)->post('/admin/cbt/questions', [
            'course' => $this->offering->curriculumCourse->course_id,
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => 'Original prompt',
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ])->assertSessionHasNoErrors()->assertRedirect('/admin/cbt');

        return QuestionVersion::sole();
    }

    private function examItem(): AssessmentItem
    {
        $this->setupItems(['exam']);
        $item = AssessmentItem::sole();
        $item->forceFill(['title' => 'Mid-term'])->save();

        return $item;
    }

    private function scheduleThroughLecturer(AssessmentItem $item): Examination
    {
        $version = QuestionVersion::sole();
        $this->as($this->marker)->post("/assessment-items/{$item->id}/exam", [
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'selections' => [['version_id' => $version->id, 'points' => '10']],
        ])->assertSessionHasNoErrors();

        return Examination::sole();
    }

    /**
     * The desk's own multiple-choice row, aimed at the bank `authorQuestion` files.
     *
     * @return array<string, mixed>
     */
    private function revision(string $prompt): array
    {
        return [
            'topic' => 'Basics',
            'kind' => 'mcq',
            'prompt' => $prompt,
            'options' => ['Unsafe', 'Safe'],
            'accepted' => 'Safe',
        ];
    }

    /** @return array<string, mixed> */
    private function sitting(string $item, string $version): array
    {
        return [
            'item' => $item,
            'title' => 'Mid-term',
            'opens_at' => now()->subHour(),
            'closes_at' => now()->addHour(),
            'duration_seconds' => 600,
            'max_attempts' => 1,
            'selections' => [['version_id' => $version, 'points' => '10']],
        ];
    }

    /**
     * A bank, an examination item and a sitting on a course and offering nobody on the lecturer desk
     * teaches: the record every scoped endpoint refuses. Build the taught records first, because the
     * fixtures above read the desk's single question version and sitting.
     *
     * @return object{offering: Offering, bank: QuestionBank, item: AssessmentItem, exam: Examination}
     */
    private function outsideTheDesk(): object
    {
        $offering = Offering::factory()->create(['curriculum_course_id' => CurriculumCourse::factory()]);
        $book = Gradebook::forceCreate([
            'offering_id' => $offering->id,
            'policy_id' => GradingPolicy::forceCreate([
                'name' => 'Elsewhere',
                'version' => 1,
                'rounding_rule' => RoundingRule::HalfUp,
            ])->id,
        ]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $book->id,
            'title' => 'Elsewhere mid-term',
            'kind' => ItemKind::Exam,
            'weight_percent' => '100',
            'maximum_score' => '10',
        ]);

        return (object) [
            'offering' => $offering,
            'bank' => QuestionBank::forceCreate([
                'course_id' => $offering->curriculumCourse->course_id,
                'topic' => 'Elsewhere',
            ]),
            'item' => $item,
            'exam' => Examination::forceCreate([
                'item_id' => $item->id,
                'opens_at' => now()->subHour(),
                'closes_at' => now()->addHour(),
                'duration_seconds' => 600,
                'max_attempts' => 1,
                'shuffle_options' => true,
            ]),
        ];
    }

    /** The taught lecturer who also holds the institution examination permission: the desk's authoring reader. */
    private function officerLecturer(): User
    {
        $this->artisan('authority:grant', [
            'user' => $this->marker->id,
            'role' => 'examination_officer',
            'scope' => 'institution',
        ])->assertSuccessful();

        return $this->marker->fresh();
    }

    /**
     * A second lecturer allocated to the same offering who holds no officer permission: the desk author
     * that an officer-restricted bank has to close on.
     */
    private function plainLecturer(): User
    {
        $lecturer = Lecturer::factory()->create();
        TeachingAllocation::factory()->create([
            'offering_id' => $this->offering->id,
            'lecturer_id' => $lecturer->id,
        ]);
        $this->artisan('authority:grant', [
            'user' => $lecturer->user->id,
            'role' => 'lecturer',
            'scope' => 'offering:'.$this->offering->id,
        ])->assertSuccessful();

        return $lecturer->user;
    }
}
