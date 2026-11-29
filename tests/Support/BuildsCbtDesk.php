<?php

namespace Tests\Support;

use App\Models\AssessmentItem;
use App\Models\Examination;
use App\Models\QuestionVersion;

/**
 * The question, examination item and sitting payload the admin CBT desk authors and reads.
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
            'options' => "Unsafe\nSafe",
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
}
