<?php

namespace Tests\Feature;

use App\Enums\Learning\ClassStatus;
use App\Enums\Learning\LearningEvent;
use App\Models\AuditLog;
use App\Models\ClassSession;
use App\Models\Offering;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class ClassSessionCodeTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->actingAs($this->academicUser('examination_officer'));
    }

    public function test_opening_a_register_leaves_the_code_unallocated_until_an_officer_issues_one(): void
    {
        $class = $this->lesson();

        $this->get($this->registerUrl($class))->assertInertia(fn (AssertableInertia $page) => $page
            ->where('session.code', null)
            ->where('session.id', $class->id));
        $this->getJson($this->dataUrl($class))->assertJsonPath('code', $this->codeUrl($class));
        $this->assertNull($class->fresh()->session_code);

        $this->post($this->codeUrl($class))->assertSessionHasNoErrors();
        $code = $class->fresh()->session_code;
        $this->assertMatchesRegularExpression('/^DEMOCSC101-[A-Z0-9]{6}$/', (string) $code);

        $this->get($this->registerUrl($class))->assertInertia(
            fn (AssertableInertia $page) => $page->where('session.code', $code),
        );
    }

    public function test_rotating_the_code_replaces_it_and_returns_to_the_register(): void
    {
        $class = $this->lesson();
        $this->post($this->codeUrl($class));
        $original = $class->fresh()->session_code;

        $this->post($this->codeUrl($class))
            ->assertRedirect($this->registerUrl($class))
            ->assertSessionHasNoErrors();

        $rotated = $class->fresh()->session_code;
        $this->assertNotSame($original, $rotated);
        $this->assertMatchesRegularExpression('/^DEMOCSC101-[A-Z0-9]{6}$/', (string) $rotated);

        $entry = AuditLog::where('subject_key', 'classes:'.$class->id)->sole();
        $this->assertSame(LearningEvent::CheckInCodeRotated->value, $entry->action);
        $this->assertSame(auth()->id(), $entry->actor_id);
        $this->assertStringNotContainsString($original, (string) json_encode($entry->details));
        $this->assertStringNotContainsString($rotated, (string) json_encode($entry->details));
    }

    public function test_issuing_the_first_code_of_a_class_leaves_no_trail(): void
    {
        $class = $this->lesson();

        $this->post($this->codeUrl($class))->assertRedirect($this->registerUrl($class));

        $this->assertNotNull($class->fresh()->session_code);
        $this->assertSame(0, AuditLog::where('subject_key', 'classes:'.$class->id)->count());
    }

    public function test_a_cancelled_class_has_no_code_and_cannot_rotate_one(): void
    {
        $class = $this->lesson(ClassStatus::Cancelled);

        $this->get($this->registerUrl($class))->assertInertia(
            fn (AssertableInertia $page) => $page->where('session.code', null),
        );
        $this->assertNull($class->fresh()->session_code);

        $this->post($this->codeUrl($class))->assertStatus(409);
        $this->assertNull($class->fresh()->session_code);
    }

    private function lesson(ClassStatus $status = ClassStatus::Scheduled): ClassSession
    {
        $starts = now()->subDays(1)->setTime(9, 0);

        return ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'Week 5 seminar',
            'status' => $status,
            'starts_at' => $starts,
            'ends_at' => $starts->copy()->addHour(),
        ]);
    }

    private function registerUrl(ClassSession $class): string
    {
        return "/admin/attendance/{$class->id}/register";
    }

    private function dataUrl(ClassSession $class): string
    {
        return "/admin/attendance/{$class->id}/register-data";
    }

    private function codeUrl(ClassSession $class): string
    {
        return "/admin/attendance/{$class->id}/code";
    }
}
