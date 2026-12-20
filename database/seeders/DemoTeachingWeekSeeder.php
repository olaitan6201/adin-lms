<?php

namespace Database\Seeders;

use App\Enums\Assessment\ItemKind;
use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\AssessmentItem;
use App\Models\Assignment;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Forum;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradeBoundary;
use App\Models\GradingPolicy;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use LogicException;

/**
 * The demo teaching week. Each demo gradebook is pinned to the A–F scale of the admission sets in
 * its roster, exactly as a real activation writes it; there is no shared course-wide policy. The demo
 * CSC101 gradebook carries the component setup a lecturer would save on it.
 */
final class DemoTeachingWeekSeeder extends Seeder
{
    public function run(): void
    {
        if (! app()->environment('local', 'testing')) {
            throw new LogicException('The teaching-week fixture is for local and test databases only.');
        }

        DB::transaction(function (): void {
            $actor = User::where('email', 'lecturer@demo.example.test')->firstOrFail();
            $first = Offering::where('external_offering_id', 'DEMO-CSC101-2026-1')->sole();
            $firstBook = app(DemoGradebookPinning::class)->book($first, $actor);
            $firstAssignment = $this->assignment($first, $firstBook);
            app(DemoGradebookComponents::class)->configure($firstBook, $firstAssignment);

            Forum::firstOrCreate([
                'offering_id' => $first->id,
                'title' => 'Computing seminar',
            ]);

            ClassSession::firstOrCreate([
                'offering_id' => $first->id,
                'title' => 'Algorithms in everyday life',
            ], [
                'status' => ClassStatus::Scheduled,
                'starts_at' => now()->addDay()->setTime(9, 0),
                'ends_at' => now()->addDay()->setTime(10, 0),
            ]);

            $this->extend($first, $firstBook, $firstAssignment, $actor);
            $this->retireLegacyPolicy();
        });
    }

    private function assignment(Offering $course, Gradebook $book, string $title = 'Computing reflection', string $instructions = 'Choose one everyday task. Describe its inputs, the steps and the result.'): Assignment
    {
        return AssessmentItem::unguarded(function () use ($book, $title, $instructions): Assignment {
            $item = AssessmentItem::firstOrCreate([
                'gradebook_id' => $book->id,
                'title' => $title,
            ], [
                'kind' => ItemKind::Assignment,
                'weight_percent' => 100,
                'maximum_score' => 10,
            ]);

            return Assignment::firstOrCreate(['item_id' => $item->id], [
                'instructions' => $instructions,
                'opens_at' => now()->subDay(),
                'due_at' => now()->addDays(2),
                'closes_at' => now()->addDays(3),
                'accepted_formats' => ['txt', 'pdf'],
                'late_policy' => ['allow' => true, 'penalty_percent' => 10],
                'max_bytes' => 1048576,
                'editable' => true,
                'group_work' => false,
            ]);
        });
    }

    /**
     * The populated demo campus carries enough learners for a queue, released results and a real
     * "this week" figure; the minimal two-learner fixture keeps its single assignment untouched.
     */
    private function extend(Offering $first, Gradebook $firstBook, Assignment $firstAssignment, User $actor): void
    {
        $registered = Enrolment::where('offering_id', $first->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->count();
        if ($registered < 10) {
            return;
        }

        $second = Offering::where('external_offering_id', 'DEMO-CSC102-2026-1')->sole();
        $secondBook = app(DemoGradebookPinning::class)->book($second, $actor);
        $secondAssignment = $this->assignment($second, $secondBook, 'Programming log', 'Record the inputs, steps and output of one small program.');
        $this->due($firstAssignment);
        $this->due($secondAssignment);

        app(DemoTeachingWeekContent::class)->seed(
            $first,
            $firstBook,
            $firstAssignment,
            $second,
            $secondBook,
            $secondAssignment,
            $actor,
            User::where('email', 'officer@demo.example.test')->firstOrFail(),
        );
    }

    /** Re-points any result still recorded against the retired course-wide demo policy, then drops it. */
    private function retireLegacyPolicy(): void
    {
        $legacy = GradingPolicy::where('name', 'Demo teaching week')->first();
        if ($legacy === null) {
            return;
        }

        foreach (Grade::where('policy_id', $legacy->id)->with('enrolment')->get() as $grade) {
            $replacement = Gradebook::where('offering_id', $grade->enrolment->offering_id)->value('policy_id');
            if ($replacement !== null) {
                $grade->forceFill(['policy_id' => $replacement])->save();
            }
        }

        if (Grade::where('policy_id', $legacy->id)->exists()) {
            return;
        }

        GradingPolicy::where('supersedes_id', $legacy->id)->update(['supersedes_id' => null]);
        GradeBoundary::where('policy_id', $legacy->id)->delete();
        $legacy->delete();
    }

    private function due(Assignment $assignment): void
    {
        $assignment->forceFill([
            'opens_at' => now()->subDays(10),
            'due_at' => now()->subDays(3),
            'closes_at' => now()->subDays(2),
        ])->save();
    }
}
