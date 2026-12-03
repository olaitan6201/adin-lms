<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Learning\ClassStatus;
use App\Enums\OfferingDeliveryMode;
use App\Models\AcademicSession;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\Student;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Support\Carbon;

trait BuildsLecturerOverview
{
    use BuildsLecturerRecords;

    /** @return array{user: User} */
    private function overviewFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $term = Semester::factory()->create([
            'session_id' => AcademicSession::factory()->create([
                'label' => '2026/2027',
                'starts_on' => now()->subMonth()->toDateString(),
                'ends_on' => now()->addMonths(6)->toDateString(),
            ])->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Amara Okeke']);
        $lecturer = Lecturer::factory()->create(['user_id' => $user->id]);
        $first = $this->offering($term, 'OVW101', 'Algorithmic Thinking', OfferingDeliveryMode::Online);
        $second = $this->offering($term, 'OVW102', 'Database Systems', OfferingDeliveryMode::Blended);
        $other = $this->offering($term, 'OVW900', 'Hidden Offering', OfferingDeliveryMode::FaceToFace);
        $this->allocate($user, $lecturer, $first);
        $this->allocate($user, $lecturer, $second);
        $stranger = User::factory()->create(['full_name' => 'Tunde Bello']);
        $this->allocate($stranger, Lecturer::factory()->create(['user_id' => $stranger->id]), $other);
        $this->withSession(['security.mfa_user' => $user->id]);

        $firstLearner = $this->learner($first, 'Ngozi Ibe', 'OVW/001', completed: true);
        $secondLearner = $this->learner($first, 'Femi Adebayo', 'OVW/002');
        $thirdLearner = $this->learner($first, 'Halima Sani', 'OVW/003');
        $fourthLearner = $this->learner($second, 'Ikenna Umeh', 'OVW/004');
        $fifthLearner = $this->learner($second, 'Jumoke Lawal', 'OVW/005');
        $otherLearner = $this->learner($other, 'Kelechi Nnamdi', 'OVW/900');
        Enrolment::factory()->withdrawn()->create(['offering_id' => $first->id]);

        $this->releasedGrade($firstLearner, '70', 1, now()->subWeeks(2), $user);
        $this->releasedGrade($secondLearner, '40', 1, now()->subWeeks(2), $user);
        $this->releasedGrade($secondLearner, '80', 2, now()->subWeek(), $user);
        $this->releasedGrade($thirdLearner, '90', 1, now()->subWeek(), $user);
        $this->releasedGrade($fourthLearner, '60', 1, now()->subWeek(), $user);
        $this->releasedGrade($fifthLearner, '100', 1, now()->addDay(), $user);

        $firstBook = $this->gradebook($first);
        $assignment = $this->assignment($this->assessmentItem($firstBook, 'Algorithms portfolio', ItemKind::Assignment));
        $this->submission($assignment, $firstLearner, now()->subDays(4), '8');
        $this->submission($assignment, $secondLearner, now()->subHours(2));
        $this->submission($assignment, $thirdLearner, now()->subHours(25));

        $secondBook = $this->gradebook($second);
        $this->assignment($this->assessmentItem($secondBook, 'Database journal', ItemKind::Assignment));

        $otherBook = $this->gradebook($other);
        $hidden = $this->assignment($this->assessmentItem($otherBook, 'Hidden coursework', ItemKind::Assignment));
        $this->submission($hidden, $otherLearner, now()->subHours(1));

        $exam = $this->assessmentItem($firstBook, 'Algorithms final', ItemKind::Exam);
        Examination::forceCreate([
            'item_id' => $exam->id,
            'opens_at' => now()->addDays(3)->setTime(11, 0),
            'closes_at' => now()->addDays(3)->setTime(12, 30),
            'duration_seconds' => 5400,
            'max_attempts' => 1,
            'shuffle_options' => true,
        ]);

        $this->classSession($first, 'Recursion clinic', now()->addDays(2)->setTime(9, 0), now()->addDays(2)->setTime(10, 30));
        $this->classSession($first, 'Out of window', now()->addDays(10)->setTime(9, 0), now()->addDays(10)->setTime(10, 0));
        $this->classSession($first, 'Recorded lecture', now()->subDay()->setTime(9, 0), now()->subDay()->setTime(10, 0));

        return ['user' => $user];
    }

    private function learner(Offering $offering, string $name, string $matric, bool $completed = false): Enrolment
    {
        return Enrolment::factory()->create([
            'offering_id' => $offering->id,
            'completed_at' => $completed ? now() : null,
            'student_id' => Student::factory()->create([
                'user_id' => User::factory()->create(['full_name' => $name])->id,
                'matric_number' => $matric,
            ])->id,
        ]);
    }

    private function classSession(Offering $offering, string $title, Carbon $startsAt, Carbon $endsAt): void
    {
        ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => $title,
            'status' => ClassStatus::Scheduled->value,
            'starts_at' => $startsAt,
            'ends_at' => $endsAt,
        ]);
    }
}
