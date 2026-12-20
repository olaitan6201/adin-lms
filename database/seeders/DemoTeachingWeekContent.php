<?php

namespace Database\Seeders;

use App\Enums\EnrolmentStatus;
use App\Enums\Learning\ClassStatus;
use App\Models\AssessmentScore;
use App\Models\Assignment;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Gradebook;
use App\Models\Offering;
use App\Models\Submission;
use App\Models\SubmissionRecipient;
use App\Models\SubmissionVersion;
use App\Models\User;
use App\Services\Assessment\AdmissionSets;
use Illuminate\Support\Carbon;

/**
 * Extended lecturer-dashboard content for the populated demo campus: submission
 * versions, some marked and some open, the peer reviews the handed-in work drew, released grades
 * and scheduled classes.
 */
final class DemoTeachingWeekContent
{
    public function seed(Offering $first, Gradebook $firstBook, Assignment $firstAssignment, Offering $second, Gradebook $secondBook, Assignment $secondAssignment, User $submitter, User $officer): void
    {
        $this->marking($first, $firstAssignment, $submitter, [
            ['at' => now()->subDays(5), 'points' => '8.00000000'],
            ['at' => now()->subDays(4), 'points' => '6.50000000'],
            ['at' => now()->subHours(30), 'points' => null],
            ['at' => now()->subHours(20), 'points' => null],
            ['at' => now()->subHours(2), 'points' => null],
        ]);
        $this->marking($second, $secondAssignment, $submitter, [
            ['at' => now()->subDays(6), 'points' => '7.00000000'],
            ['at' => now()->subDays(2), 'points' => null],
            ['at' => now()->subHours(5), 'points' => null],
            ['at' => now()->subHour(), 'points' => null],
        ]);
        $this->grades($firstBook, $first, $submitter, $officer);
        $this->grades($secondBook, $second, $submitter, $officer);
        app(DemoPeerReviews::class)->pair($firstAssignment);
        $this->classes($first);
    }

    /** @param list<array{at: Carbon, points: ?string}> $plan */
    private function marking(Offering $course, Assignment $assignment, User $submitter, array $plan): void
    {
        $enrolments = Enrolment::query()
            ->with('student')
            ->where('offering_id', $course->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->take(count($plan))
            ->get();

        foreach ($enrolments->values() as $index => $enrolment) {
            $submission = Submission::firstOrCreate([
                'assignment_id' => $assignment->id,
                'enrolment_id' => $enrolment->id,
            ]);
            $version = SubmissionVersion::firstOrCreate([
                'submission_id' => $submission->id,
                'revision' => 1,
            ], [
                'receipt' => 'DEMO-'.$course->external_offering_id.'-'.$enrolment->id,
                'submitted_at' => $plan[$index]['at'],
                'submitted_by' => $enrolment->student?->user_id ?? $submitter->id,
                'body' => 'Submitted work for the lecturer dashboard fixture.',
            ]);
            SubmissionRecipient::firstOrCreate([
                'version_id' => $version->id,
                'enrolment_id' => $enrolment->id,
            ]);
            if ($plan[$index]['points'] !== null) {
                AssessmentScore::firstOrCreate([
                    'item_id' => $assignment->item_id,
                    'enrolment_id' => $enrolment->id,
                    'revision' => 1,
                ], [
                    'points' => $plan[$index]['points'],
                    'submission_version_id' => $version->id,
                    'changed_by' => $submitter->id,
                    'changed_at' => $plan[$index]['at']->copy()->addDay(),
                    'reason' => 'Mark recorded for the lecturer dashboard fixture.',
                ]);
            }
        }
    }

    /**
     * Released results for two thirds of the roster, spread across the bands. The rest are left with no
     * result at all, which is what keeps the sheet's awaiting counts honest.
     */
    private function grades(Gradebook $book, Offering $course, User $marker, User $officer): void
    {
        $enrolments = Enrolment::query()
            ->where('offering_id', $course->id)
            ->where('status', EnrolmentStatus::Registered->value)
            ->orderBy('id')
            ->get();
        $sets = app(AdmissionSets::class)->forEnrolments($enrolments);
        $results = app(DemoResultRelease::class);
        $target = (int) ceil($enrolments->count() * 2 / 3);
        $issued = 0;

        foreach ($enrolments->take($target) as $enrolment) {
            // The calculation reads the scale pinned to the learner's admission set, so an unplaced learner
            // has no scale to grade against here either.
            if (! isset($sets[$enrolment->id]) || $results->calculated($enrolment)) {
                continue;
            }

            $issued++;
            $percent = 50 + (($issued - 1) * 7) % 41;
            if ($issued <= 2) {
                $results->releaseAfterCorrection($book, $enrolment, $marker, $officer, $percent, $percent - 12);

                continue;
            }

            $results->release($book, $enrolment, $marker, $officer, $percent);
        }
    }

    private function classes(Offering $course): void
    {
        ClassSession::firstOrCreate(['offering_id' => $course->id, 'title' => 'Recorded lecture'], [
            'status' => ClassStatus::Scheduled,
            'starts_at' => now()->subDay()->setTime(9, 0),
            'ends_at' => now()->subDay()->setTime(10, 0),
        ]);
        ClassSession::firstOrCreate(['offering_id' => $course->id, 'title' => 'Problem-solving workshop'], [
            'status' => ClassStatus::Scheduled,
            'starts_at' => now()->addDays(2)->setTime(9, 0),
            'ends_at' => now()->addDays(2)->setTime(10, 30),
        ]);
    }
}
