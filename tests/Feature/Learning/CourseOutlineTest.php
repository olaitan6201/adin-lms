<?php

namespace Tests\Feature\Learning;

use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\Examination;
use App\Models\Gradebook;
use App\Models\Module;
use Database\Seeders\DemoTeachingWeekSeeder;
use Inertia\Testing\AssertableInertia as Page;

/**
 * The course-work rows are read on the learner's own player URL, where the desk's row words still apply.
 */
class CourseOutlineTest extends LearningTestCase
{
    public function test_course_work_rows_link_to_deliveries_without_paper_or_answers(): void
    {
        $this->seed(DemoTeachingWeekSeeder::class);
        $lesson = Module::where('offering_id', $this->offering->id)->sole();
        $gradebook = Gradebook::where('offering_id', $this->offering->id)->sole();
        AssessmentItem::where('gradebook_id', $gradebook->id)->update(['module_id' => $lesson->id]);
        $item = AssessmentItem::forceCreate([
            'gradebook_id' => $gradebook->id, 'module_id' => $lesson->id,
            'kind' => 'exam', 'title' => 'Concept check', 'weight_percent' => 0, 'maximum_score' => 5,
        ]);
        Examination::forceCreate([
            'item_id' => $item->id, 'opens_at' => now()->addDay(), 'closes_at' => now()->addDays(2),
            'duration_seconds' => 600, 'max_attempts' => 1, 'shuffle_options' => true,
        ]);
        $url = $this->play.'?lesson='.$lesson->id;

        $this->actingAs($this->learner)->get($url)->assertInertia(fn (Page $p) => $p
            ->where('player.activities', fn ($rows) => $this->rowsCarryNoPaper($rows)
                && $this->rowMatches($rows, null, 'Assignment', null, '/assignments/')
                && $this->rowMatches($rows, 'Concept check', 'Quiz', 'Upcoming · 0% of result', route('student.exams'))));

        $this->post(route('assignments.submit', Assignment::sole()), ['body' => 'First measure the distance.'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->get($url)->assertInertia(fn (Page $p) => $p
            ->where('player.activities', fn ($rows) => $this->rowMatches($rows, null, 'Assignment', 'Submitted · 20% of result', null)));
    }

    /**
     * @param  iterable<array<string, mixed>>  $rows
     */
    private function rowMatches(iterable $rows, ?string $title, string $kind, ?string $detail, ?string $href): bool
    {
        $rows = collect($rows);
        $row = $title === null ? $rows->firstWhere('kindLabel', $kind) : $rows->firstWhere('title', $title);
        if ($row === null) {
            return false;
        }

        return $row['kindLabel'] === $kind
            && ($detail === null || $row['detailLabel'] === $detail)
            && ($href === null || str_contains((string) $row['href'], $href));
    }

    /** @param  iterable<array<string, mixed>>  $rows */
    private function rowsCarryNoPaper(iterable $rows): bool
    {
        foreach ($rows as $row) {
            if (array_key_exists('questions', $row) || array_key_exists('answers', $row) || array_key_exists('scores', $row)) {
                return false;
            }
        }

        return count($rows) > 0;
    }
}
