<?php

namespace Tests\Support;

use App\Enums\Assessment\ItemKind;
use App\Enums\Learning\ClassStatus;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Enums\TeachingPlanStatus;
use App\Models\AcademicSession;
use App\Models\AssessmentItem;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\Examination;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\TeachingPlan;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Support\Carbon;

trait BuildsLecturerCourses
{
    use BuildsLecturerOverview;

    /** @return array{user: User, stranger: User, recordingLabels: list<string>} */
    private function coursesFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $session = AcademicSession::factory()->create([
            'label' => '2026/2027',
            'starts_on' => now()->subMonths(6)->toDateString(),
            'ends_on' => now()->addMonths(6)->toDateString(),
        ]);
        $term = Semester::factory()->create([
            'session_id' => $session->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
        ]);
        $pastTerm = Semester::factory()->create([
            'session_id' => $session->id,
            'position' => 2,
            'starts_on' => now()->subYear()->toDateString(),
            'ends_on' => now()->subMonths(7)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Amara Okeke']);
        $lecturer = Lecturer::factory()->create(['user_id' => $user->id]);
        $published = $this->offering($term, 'CRS101', 'Algorithmic Thinking', OfferingDeliveryMode::Online, OfferingStatus::Published);
        $draft = $this->offering($term, 'CRS102', 'Database Systems', OfferingDeliveryMode::Blended, OfferingStatus::Draft);
        $unpublished = $this->offering($term, 'CRS103', 'Network Security', OfferingDeliveryMode::FaceToFace, OfferingStatus::Unpublished);
        $archived = $this->offering($term, 'CRS104', 'Legacy Systems', OfferingDeliveryMode::Online, OfferingStatus::Archived);
        $past = $this->offering($pastTerm, 'CRS105', 'Last Year Seminar', OfferingDeliveryMode::Online, OfferingStatus::Published);
        $hidden = $this->offering($term, 'CRS900', 'Hidden Offering', OfferingDeliveryMode::FaceToFace, OfferingStatus::Published);
        foreach ([$published, $draft, $unpublished, $archived, $past] as $offering) {
            $this->allocate($user, $lecturer, $offering);
        }
        $stranger = User::factory()->create(['full_name' => 'Tunde Bello']);
        $this->allocate($stranger, Lecturer::factory()->create(['user_id' => $stranger->id]), $hidden);

        $strong = $this->learner($published, 'Ngozi Ibe', 'CRS/001', completed: true);
        $elite = $this->learner($published, 'Femi Adebayo', 'CRS/002');
        $steady = $this->learner($published, 'Halima Sani', 'CRS/003');
        $unpublishedResult = $this->learner($published, 'Yemi Ojo', 'CRS/004');
        $borderlineHigh = $this->learner($draft, 'Ikenna Umeh', 'CRS/005');
        $borderlineLow = $this->learner($draft, 'Jumoke Lawal', 'CRS/006');
        $risk = $this->learner($unpublished, 'Kelechi Nnamdi', 'CRS/007');
        $pastLearner = $this->learner($past, 'Old Student', 'CRS/105');
        $hiddenLearner = $this->learner($hidden, 'Hidden Learner', 'CRS/900');
        Enrolment::factory()->withdrawn()->create(['offering_id' => $published->id]);

        $this->releasedGrade($strong, '90', 1, now()->subWeeks(2), $user);
        $this->releasedGrade($elite, '80', 1, now()->subWeeks(2), $user);
        $this->releasedGrade($steady, '40', 1, now()->subWeeks(3), $user);
        $this->releasedGrade($steady, '60', 2, now()->subWeek(), $user);
        $this->releasedGrade($unpublishedResult, '95', 1, now()->addDay(), $user);
        $this->releasedGrade($borderlineHigh, '59', 1, now()->subWeek(), $user);
        $this->releasedGrade($borderlineLow, '50', 1, now()->subWeek(), $user);
        $this->releasedGrade($risk, '49', 1, now()->subWeek(), $user);
        $this->releasedGrade($pastLearner, '100', 1, now()->subWeek(), $user);
        $this->releasedGrade($hiddenLearner, '100', 1, now()->subWeek(), $user);

        $book = $this->gradebook($published);
        $assignment = $this->assignment($this->assessmentItem($book, 'Algorithms portfolio', ItemKind::Assignment));
        $this->submission($assignment, $strong, now()->subDays(4), '8');
        $this->submission($assignment, $elite, now()->subHours(2));
        $this->submission($assignment, $steady, now()->subHours(25));
        $hiddenBook = $this->gradebook($hidden);
        $hiddenTask = $this->assignment($this->assessmentItem($hiddenBook, 'Hidden coursework', ItemKind::Assignment));
        $this->submission($hiddenTask, $hiddenLearner, now()->subHours(1));

        $this->examination($this->assessmentItem($book, 'Algorithms final', ItemKind::Exam));
        $this->examination($this->assessmentItem($hiddenBook, 'Hidden final', ItemKind::Exam));

        $this->teachingPlan($published, $user, 1, TeachingPlanStatus::Rejected, now()->subWeeks(3));
        $this->teachingPlan($published, $user, 2, TeachingPlanStatus::Submitted, now()->subWeeks(2));
        $this->teachingPlan($draft, $user, 1, TeachingPlanStatus::Approved, now()->subWeek());
        $this->teachingPlan($hidden, $user, 1, TeachingPlanStatus::Submitted, now()->subWeek());

        $this->timedClass($published, 'Recursion clinic', now()->addDays(2)->setTime(9, 0), 120);
        $this->timedClass($published, 'Postponed clinic', now()->addDays(3)->setTime(9, 0), 60, ClassStatus::Cancelled);
        $this->timedClass($published, 'Yesterday lecture', now()->startOfHour()->subDay(), 60);
        $recordingLabels = [];
        for ($hour = 1; $hour <= 6; $hour++) {
            $startsAt = now()->startOfHour()->subHours($hour);
            $this->timedClass($draft, 'Tutorial '.$hour, $startsAt, 20);
            $recordingLabels[] = 'CRS102 · Recording '.$startsAt->copy()->addMinutes(20)->format('j M');
        }
        $this->timedClass($hidden, 'Hidden seminar', now()->startOfHour()->subDay(), 300);

        return ['user' => $user, 'stranger' => $stranger, 'recordingLabels' => $recordingLabels];
    }

    /** @return array{user: User} */
    private function emptyCoursesFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $user = User::factory()->create(['full_name' => 'Solo Lecturer']);
        Lecturer::factory()->create(['user_id' => $user->id]);

        return ['user' => $user];
    }

    /** @return array{user: User, offering: Offering} */
    private function unmeasuredCoursesFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $term = Semester::factory()->create([
            'session_id' => AcademicSession::factory()->create()->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(2)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Solo Lecturer']);
        $lecturer = Lecturer::factory()->create(['user_id' => $user->id]);
        $offering = $this->offering($term, 'ONE101', 'Solo Module', OfferingDeliveryMode::Online);
        $this->allocate($user, $lecturer, $offering);

        return ['user' => $user, 'offering' => $offering];
    }

    private function timedClass(
        Offering $offering,
        string $title,
        Carbon $startsAt,
        int $minutes,
        ClassStatus $status = ClassStatus::Scheduled,
    ): void {
        ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => $title,
            'status' => $status->value,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes($minutes),
        ]);
    }

    private function examination(AssessmentItem $item): void
    {
        Examination::forceCreate([
            'item_id' => $item->id,
            'opens_at' => now()->addDays(3)->setTime(11, 0),
            'closes_at' => now()->addDays(3)->setTime(12, 30),
            'duration_seconds' => 5400,
            'max_attempts' => 1,
            'shuffle_options' => true,
        ]);
    }

    private function teachingPlan(
        Offering $offering,
        User $author,
        int $revision,
        TeachingPlanStatus $status,
        Carbon $submittedAt,
    ): void {
        TeachingPlan::forceCreate([
            'offering_id' => $offering->id,
            'author_id' => $author->id,
            'revision' => $revision,
            'status' => $status->value,
            'snapshot' => ['fixture' => true],
            'submitted_at' => $submittedAt,
        ]);
    }
}
