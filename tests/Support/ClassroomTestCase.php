<?php

namespace Tests\Support;

use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Offering;
use App\Models\RolePermission;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

abstract class ClassroomTestCase extends TestCase
{
    use AcademicAccess, RefreshDatabase {
        academicUser as protected;
    }

    protected Offering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->travelTo(CarbonImmutable::parse('2026-11-24 10:00', config('app.timezone')));
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->sole();
    }

    /** The classroom is scoped by the offering uuid in the path, not by a query string. */
    protected function deskUrl(?Offering $offering = null): string
    {
        return '/admin/classroom/'.($offering ?? $this->offering)->id;
    }

    /** The write route carries both the path offering and the session being edited. */
    protected function storeUrl(ClassSession $session): string
    {
        return route('admin.classroom.store', [
            'offering' => $session->offering_id,
            'session' => $session->id,
        ]);
    }

    /** @return array<string, string> */
    protected function draft(): array
    {
        return [
            'offering' => $this->offering->external_offering_id,
            'title' => 'Week 3 seminar',
            'date' => '2026-12-01',
            'start' => '09:00',
            'duration' => '90 min',
            'meetingLink' => 'https://conference.example.test/room',
        ];
    }

    protected function classSession(ClassStatus $status = ClassStatus::Scheduled): ClassSession
    {
        return ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'Week 3 seminar',
            'status' => $status,
            'starts_at' => '2026-12-01 09:00:00',
            'ends_at' => '2026-12-01 10:30:00',
            'meeting_url' => 'https://conference.example.test/room',
        ]);
    }

    protected function material(?Offering $offering = null): LearningMaterial
    {
        return LearningMaterial::whereHas(
            'module',
            fn ($query) => $query->where('offering_id', ($offering ?? $this->offering)->id),
        )->sole();
    }

    protected function materialClass(LearningMaterial $material): ClassSession
    {
        $session = $this->classSession(ClassStatus::Held);
        $session->forceFill(['recording_material_id' => $material->id])->save();

        return $session;
    }

    protected function deliveryOnlyUser(): User
    {
        $user = $this->academicUser();
        RolePermission::whereHas('role', fn ($query) => $query->where('code', 'institutional_admin'))
            ->whereHas('permission', fn ($query) => $query->where('code', 'curriculum.edit'))
            ->delete();

        return $user;
    }

    protected function person(string $name): User
    {
        return User::whereEmail($name.'@demo.example.test')->sole();
    }

    protected function questionsUrl(ClassSession $session, ?Offering $offering = null): string
    {
        $offeringId = ($offering ?? $this->offering)->id;

        return "/courses/{$offeringId}/learning/classes/{$session->id}/questions";
    }

    protected function askQuestion(ClassSession $session): string
    {
        $this->actingAs($this->person('ada'))->postJson($this->questionsUrl($session), ['body' => 'How does this work?'])
            ->assertCreated();

        return (string) DB::table('class_questions')->where('class_id', $session->id)->sole()->id;
    }

    /** @return list<array<string, mixed>> */
    protected function questionRows(): array
    {
        return DB::table('class_questions')->orderBy('id')->get()
            ->map(fn (object $row): array => (array) $row)->all();
    }

    protected function questionStaff(string $role): User
    {
        return match ($role) {
            'admin' => $this->academicUser()->fresh(),
            default => $this->person('lecturer'),
        };
    }
}
