<?php

namespace Tests\Feature;

use App\Enums\Learning\ClassroomAuditAction;
use App\Models\Attendance;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use App\Models\Offering;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerClassroom;
use Tests\TestCase;

class LecturerClassroomActionsTest extends TestCase
{
    use BuildsLecturerClassroom;
    use RefreshDatabase;

    private array $fixture;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->fixture = $this->classroomFixture();
        $this->withSession(['security.mfa_user' => $this->fixture['user']->id])
            ->actingAs($this->fixture['user']->fresh());
    }

    public function test_a_lecturer_schedules_a_class_in_their_offering(): void
    {
        $this->post('/lecturer/classroom', $this->schedulePayload($this->fixture['offering']->external_offering_id))
            ->assertRedirect(route('lecturer.classroom'));

        $this->assertDatabaseHas('classes', [
            'offering_id' => $this->fixture['offering']->id,
            'title' => 'Revision clinic',
        ]);
        $this->assertDatabaseHas('audit_logs', ['action' => ClassroomAuditAction::Scheduled->value]);
    }

    public function test_a_lecturer_cannot_schedule_into_a_foreign_offering(): void
    {
        $this->post('/lecturer/classroom', $this->schedulePayload($this->foreignOffering()->external_offering_id))
            ->assertForbidden();

        $this->assertDatabaseMissing('classes', ['title' => 'Revision clinic']);
    }

    public function test_a_lecturer_edits_a_class_but_not_another_lecturers_class(): void
    {
        $live = $this->fixture['live'];
        $payload = $this->schedulePayload(
            $this->fixture['offering']->external_offering_id,
            'Tutorial: revised',
            $live->starts_at->format('Y-m-d'),
            $live->starts_at->format('H:i'),
        );

        $this->post('/lecturer/classroom/'.$live->id, $payload)->assertRedirect(route('lecturer.classroom'));
        $this->assertSame('Tutorial: revised', $live->fresh()->title);

        $hidden = ClassSession::query()->where('title', 'Hidden seminar')->firstOrFail();
        $this->post('/lecturer/classroom/'.$hidden->id, $payload)->assertForbidden();
        $this->assertSame('Hidden seminar', $hidden->fresh()->title);
    }

    public function test_the_register_reads_and_saves_for_an_allocated_class_only(): void
    {
        $live = $this->fixture['live'];
        $data = $this->get('/lecturer/classroom/sessions/'.$live->id.'/register-data')
            ->assertOk()
            ->json();

        $this->assertCount(3, $data['participants']);
        $this->assertSame('/lecturer/classroom/sessions/'.$live->id.'/register', $data['store']);
        $this->assertSame('/lecturer/classroom/sessions/'.$live->id.'/register/code', $data['code']);

        $marks = $data['participants'];
        $this->post('/lecturer/classroom/sessions/'.$live->id.'/register', [
            'marks' => collect($marks)->mapWithKeys(fn (array $learner): array => [
                $learner['value'] => ['status' => 'present'],
            ])->all(),
        ])->assertRedirect(route('lecturer.classroom'));
        $this->assertSame(3, Attendance::query()->where('class_id', $live->id)->where('status', 'present')->count());

        $hidden = ClassSession::query()->where('title', 'Hidden seminar')->firstOrFail();
        $this->get('/lecturer/classroom/sessions/'.$hidden->id.'/register-data')->assertForbidden();
        $this->post('/lecturer/classroom/sessions/'.$hidden->id.'/register/code')->assertForbidden();
    }

    public function test_a_recording_attaches_only_from_the_same_offering(): void
    {
        $live = $this->fixture['live'];
        $material = $this->fixture['material'];

        $this->post('/lecturer/classroom/sessions/'.$live->id.'/recording', [
            'recordingMaterialId' => $material->id,
        ])->assertRedirect(route('lecturer.classroom'));

        $this->assertSame($material->id, $live->fresh()->recording_material_id);
        $this->assertDatabaseHas('audit_logs', [
            'action' => ClassroomAuditAction::RecordingAttached->value,
            'subject_key' => AuditLog::subject($live),
        ]);

        $foreign = LearningMaterial::query()->where('title', 'Foreign recording')->firstOrFail();
        $this->post('/lecturer/classroom/sessions/'.$live->id.'/recording', [
            'recordingMaterialId' => $foreign->id,
        ])->assertSessionHasErrors('recordingMaterialId');

        $hidden = ClassSession::query()->where('title', 'Hidden seminar')->firstOrFail();
        $this->post('/lecturer/classroom/sessions/'.$hidden->id.'/recording', [
            'recordingMaterialId' => $material->id,
        ])->assertForbidden();
    }

    public function test_lookups_are_scoped_to_the_lecturers_allocations(): void
    {
        $this->get('/lecturer/classroom/offerings?q=ACC302')
            ->assertOk()
            ->assertJsonPath('options.0.value', $this->fixture['offering']->external_offering_id);
        $this->get('/lecturer/classroom/offerings?q=ENG210')->assertOk()->assertJsonCount(0, 'options');

        $own = '/lecturer/classroom/offerings/'.$this->fixture['offering']->id.'/recordings?q=Tutorial';
        $this->get($own)->assertOk()->assertJsonPath('options.0.value', $this->fixture['material']->id);

        $foreign = '/lecturer/classroom/offerings/'.$this->foreignOffering()->id.'/recordings?q=Foreign';
        $this->get($foreign)->assertForbidden();
    }

    private function schedulePayload(
        string $offering,
        string $title = 'Revision clinic',
        ?string $date = null,
        string $start = '11:00',
    ): array {
        return [
            'offering' => $offering,
            'title' => $title,
            'date' => $date ?? now()->addWeek()->toDateString(),
            'start' => $start,
            'duration' => '60 min',
        ];
    }

    private function foreignOffering(): Offering
    {
        return Offering::query()
            ->whereHas('curriculumCourse.course', fn ($course) => $course->where('code', 'ENG210'))
            ->firstOrFail();
    }
}
