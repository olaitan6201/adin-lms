<?php

namespace Tests\Support;

use App\Enums\Learning\AttendanceStatus;
use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\MeetingProvider;
use App\Enums\OfferingDeliveryMode;
use App\Enums\OfferingStatus;
use App\Models\AcademicSession;
use App\Models\ClassSession;
use App\Models\Enrolment;
use App\Models\LearningMaterial;
use App\Models\Lecturer;
use App\Models\Module;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Support\Carbon;

/**
 * One lecturer's ACC302 offering with a live, a scheduled, a cancelled and a completed
 * class, a recording in the offering, a foreign recording and a second lecturer's class.
 */
trait BuildsLecturerClassroom
{
    use BuildsLecturerWorkspace;

    /**
     * @return array{
     *     user: User,
     *     stranger: User,
     *     offering: Offering,
     *     live: ClassSession,
     *     completed: ClassSession,
     *     material: LearningMaterial
     * }
     */
    private function classroomFixture(): array
    {
        $this->seed(AuthoritySeeder::class);
        $term = Semester::factory()->create([
            'session_id' => AcademicSession::factory()->create([
                'label' => '2026/2027',
                'starts_on' => now()->subMonths(6)->toDateString(),
                'ends_on' => now()->addMonths(6)->toDateString(),
            ])->id,
            'position' => 1,
            'starts_on' => now()->subMonth()->toDateString(),
            'ends_on' => now()->addMonths(4)->toDateString(),
        ]);
        $user = User::factory()->create(['full_name' => 'Amara Okeke']);
        $lecturer = Lecturer::factory()->create(['user_id' => $user->id]);
        $offering = $this->offering($term, 'ACC302', 'Financial Accounting', OfferingDeliveryMode::Online, OfferingStatus::Published);
        $this->allocate($user, $lecturer, $offering);
        $stranger = User::factory()->create(['full_name' => 'Tunde Bello']);
        $hidden = $this->offering($term, 'ENG210', 'Narrative Voice', OfferingDeliveryMode::FaceToFace, OfferingStatus::Published);
        $this->allocate($stranger, Lecturer::factory()->create(['user_id' => $stranger->id]), $hidden);

        $learners = collect([1, 2, 3])->map(fn (int $number): Enrolment => $this->learner(
            $offering,
            'Learner '.$number,
            'ACC/00'.$number,
        ));
        $live = $this->classroomSession($offering, 'Tutorial: consolidation', now()->subMinutes(20), 60, MeetingProvider::Jitsi, 'https://meet.example/adin-acc302');
        $this->recordAttendance($live, $learners[0], AttendanceStatus::Present);
        $this->recordAttendance($live, $learners[1], AttendanceStatus::Present);
        $this->classroomSession($offering, 'Workshop: narrative voice', now()->addDay()->setTime(10, 0), 90);
        $this->classroomSession($offering, 'Cancelled clinic', now()->subDay()->setTime(9, 0), 60, null, null, ClassStatus::Cancelled);
        $completed = $this->classroomSession($offering, 'Practical briefing: titration', now()->subDays(4)->setTime(9, 0), 120, MeetingProvider::Custom, 'https://example.test/room');
        $this->recordAttendance($completed, $learners[0], AttendanceStatus::Present);

        $module = Module::factory()->create(['offering_id' => $offering->id, 'title' => 'Week 3 — Volumetric analysis']);
        $material = LearningMaterial::factory()->create(['module_id' => $module->id, 'title' => 'Tutorial recording']);
        $completed->forceFill(['recording_material_id' => $material->id])->save();
        $foreignModule = Module::factory()->create(['offering_id' => $hidden->id, 'title' => 'Hidden module']);
        $foreign = LearningMaterial::factory()->create(['module_id' => $foreignModule->id, 'title' => 'Foreign recording']);
        $hiddenClass = $this->classroomSession($hidden, 'Hidden seminar', now()->subHours(2), 60);
        $hiddenClass->forceFill(['recording_material_id' => $foreign->id])->save();
        $borrowed = $this->classroomSession($offering, 'Foreign archive', now()->subDays(6)->setTime(9, 0), 60);
        $borrowed->forceFill(['recording_material_id' => $foreign->id])->save();

        return [
            'user' => $user,
            'stranger' => $stranger,
            'offering' => $offering,
            'live' => $live,
            'completed' => $completed,
            'material' => $material,
        ];
    }

    /** @param array{user: User, offering: Offering} $fixture */
    private function openClassroom(array $fixture): array
    {
        $page = $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/classroom/'.$fixture['offering']->id);
        $page->assertOk();

        return $page->inertiaProps();
    }

    private function classroomSession(
        Offering $offering,
        string $title,
        Carbon $startsAt,
        int $minutes,
        ?MeetingProvider $provider = null,
        ?string $url = null,
        ClassStatus $status = ClassStatus::Scheduled,
    ): ClassSession {
        return ClassSession::forceCreate([
            'offering_id' => $offering->id,
            'title' => $title,
            'status' => $status->value,
            'starts_at' => $startsAt,
            'ends_at' => $startsAt->copy()->addMinutes($minutes),
            'meeting_provider' => $provider?->value,
            'meeting_url' => $url,
        ]);
    }
}
