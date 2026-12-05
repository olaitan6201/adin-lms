<?php

namespace Tests\Feature\Admin;

use App\Models\ClassSession;
use App\Models\Course;
use App\Models\Offering;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Database\Eloquent\Factories\Sequence;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The three rail pickers share one lookup contract, so the shell can render any of them with the
 * same control: a 2-character floor, a trimmed query, 20 options, private no-store and the ability
 * the destination route already requires.
 */
final class AdminDeskPickerLookupTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $offering;

    private const LOOKUPS = ['/admin/offerings', '/admin/course/options', '/admin/attendance/sessions'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->offering = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
    }

    public function test_the_offering_lookup_carries_the_uuid_beside_the_external_code(): void
    {
        $this->academicUser();

        $response = $this->getJson('/admin/offerings?q=DEMO-CSC101-2026-1')->assertOk();
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $response->assertJsonPath('options.0.value', 'DEMO-CSC101-2026-1')
            ->assertJsonPath('options.0.record', $this->offering->id)
            ->assertJsonPath('options.0.label', 'DEMO-CSC101 · Introduction to Computing');
    }

    public function test_the_course_lookup_returns_course_uuids(): void
    {
        $this->academicUser();
        $course = Course::whereCode('DEMO-CSC101')->firstOrFail();

        $this->getJson('/admin/course/options?q=DEMO-CSC101')
            ->assertOk()
            ->assertJsonPath('options.0.value', $course->id)
            ->assertJsonPath('options.0.description', 'DEMO-CSC101');
    }

    public function test_the_session_lookup_names_the_class_its_course_and_its_state(): void
    {
        $this->academicUser('examination_officer');
        $class = ClassSession::forceCreate([
            'offering_id' => $this->offering->id,
            'title' => 'Picker contract seminar',
            'status' => 'held',
            'starts_at' => '2026-11-20 09:00:00',
            'ends_at' => '2026-11-20 10:00:00',
        ]);

        $this->getJson('/admin/attendance/sessions?q=Picker')
            ->assertOk()
            ->assertJsonPath('options.0.value', $class->id)
            ->assertJsonPath('options.0.label', 'Picker contract seminar — DEMO-CSC101 · 20 Nov 2026 09:00')
            ->assertJsonPath('options.0.description', 'closed');
    }

    public function test_every_lookup_trims_the_query_and_holds_a_two_character_floor(): void
    {
        $this->academicUser('super_admin');

        foreach (self::LOOKUPS as $url) {
            $short = $this->getJson($url.'?q=%20C%20');
            $short->assertOk()->assertExactJson(['options' => []]);
            $this->assertStringContainsString('no-store', (string) $short->headers->get('Cache-Control'));
        }
    }

    public function test_every_lookup_rejects_a_query_over_the_column_length(): void
    {
        $this->academicUser('super_admin');

        foreach (self::LOOKUPS as $url) {
            $this->getJson($url.'?q='.str_repeat('x', 192))->assertUnprocessable();
        }
    }

    public function test_the_course_lookup_caps_its_options_at_twenty(): void
    {
        $this->academicUser();
        Course::factory()->count(21)->sequence(
            fn (Sequence $sequence): array => ['code' => 'CAP-'.str_pad((string) $sequence->index, 3, '0', STR_PAD_LEFT)],
        )->create();

        $this->getJson('/admin/course/options?q=CAP')->assertOk()->assertJsonCount(20, 'options');
    }

    public function test_each_lookup_answers_forbidden_without_the_ability_its_destination_requires(): void
    {
        $this->academicUser('examination_officer');

        $this->getJson('/admin/offerings?q=DEMO')->assertForbidden();
        $this->getJson('/admin/course/options?q=DEMO')->assertForbidden();

        $this->academicUser('registrar');
        $this->getJson('/admin/attendance/sessions?q=Picker')->assertForbidden();
    }
}
