<?php

namespace Tests\Feature\Admin;

use App\Enums\OfferingAuditAction;
use App\Models\AuditLog;
use App\Models\CurriculumCourse;
use App\Models\LessonProgress;
use App\Models\Module;
use App\Models\Offering;
use App\Models\Semester;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * B-03 intake surface: hand offering registration, roster-feed replay and the structure copy the
 * delivery desk exposes. The endpoints are declared in routes/web/admin-delivery.php, which is
 * mounted in bootstrap/app.php, so every assertion here runs against the registered routes.
 */
final class DeliveryIntakeTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $published;

    private Offering $emptyNextTerm;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->published = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->emptyNextTerm = Offering::whereExternalOfferingId('DEMO-CSC101-2026-2')->firstOrFail();
    }

    public function test_the_intake_affordances_answer_the_entitled_desk_role(): void
    {
        $this->academicUser();
        $course = CurriculumCourse::whereHas('course', fn ($q) => $q->where('code', 'DEMO-CSC101'))->sole();

        $this->get('/admin/delivery')->assertOk();
        $lookup = $this->getJson('/admin/delivery/intake/courses?q=Introduction');
        $lookup->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $course->id);
        $this->assertStringContainsString('no-store', (string) $lookup->headers->get('Cache-Control'));

        // Each word has to match somewhere in the code or title, so a non-contiguous phrase still finds it.
        $this->getJson('/admin/delivery/intake/courses?q=computing%20101')
            ->assertOk()
            ->assertJsonPath('options.0.value', $course->id);
        $this->getJson('/admin/delivery/intake/courses?q=computing%20999')->assertOk()->assertJsonCount(0, 'options');

        $this->post('/admin/delivery/intake')->assertSessionHasErrors([
            'curriculum_course_id', 'semester_id', 'section', 'delivery_mode',
        ]);
    }

    public function test_the_copy_source_lookup_offers_only_another_term_of_the_same_course(): void
    {
        $this->academicUser();
        $url = "/admin/delivery/{$this->emptyNextTerm->id}/copy-sources";

        $lookup = $this->getJson("$url?q=DEMO-CSC101");
        $lookup->assertOk()
            ->assertJsonCount(1, 'options')
            ->assertJsonPath('options.0.value', $this->published->id);
        $this->assertStringContainsString('no-store', (string) $lookup->headers->get('Cache-Control'));

        $this->getJson("$url?q=CSC102")->assertOk()->assertJsonCount(0, 'options');
        $this->getJson("$url?q=C")->assertOk()->assertJsonCount(0, 'options');
        $this->getJson('/admin/delivery/not-a-uuid/copy-sources?q=CSC101')->assertNotFound();
    }

    public function test_the_copy_source_lookup_is_refused_without_the_delivery_capability(): void
    {
        $this->academicUser('ict_admin');

        $this->getJson("/admin/delivery/{$this->emptyNextTerm->id}/copy-sources?q=CSC101")->assertForbidden();
    }

    public function test_an_unentitled_role_is_refused_every_intake_write(): void
    {
        $user = $this->academicUser('ict_admin');
        $this->assertTrue(Gate::forUser($user)->denies('create', Offering::class));
        $this->assertTrue(Gate::forUser($user)->denies('importRoster', Offering::class));
        $this->assertTrue(Gate::forUser($user)->denies('copyStructure', $this->published));

        $this->post('/admin/delivery/intake', $this->intakePayload())->assertForbidden();
        $this->post('/admin/delivery/roster', [
            'feed' => UploadedFile::fake()->createWithContent('feed.csv', $this->feed('registered', 9)),
            'offering' => 'DEMO-CSC101-2026-1',
        ])->assertForbidden();
        $this->post("/admin/delivery/{$this->emptyNextTerm->id}/copy-structure", ['source_id' => $this->published->id])
            ->assertForbidden();
        $this->assertSame(3, Offering::count());
    }

    public function test_a_hand_intake_registers_a_draft_offering_and_audits_the_create(): void
    {
        $user = $this->academicUser();

        $this->post('/admin/delivery/intake', $this->intakePayload())
            ->assertRedirect('/admin/delivery')
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC102-2027-B is registered as a draft offering.');

        $this->get('/admin/delivery')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('receipt', 'DEMO-CSC102-2027-B is registered as a draft offering.'));

        $offering = Offering::whereExternalOfferingId('DEMO-CSC102-2027-B')->firstOrFail();
        $this->assertTrue(Str::isUuid((string) $offering->id));
        $this->assertSame('draft', $offering->status->value);
        $this->assertSame('B', $offering->section);
        $this->assertSame('online', $offering->delivery_mode);

        $audit = AuditLog::where('action', OfferingAuditAction::OfferingCreated->value)->sole();
        $this->assertSame('offerings:'.$offering->id, $audit->subject_key);
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame($offering->external_offering_id, $audit->details['external_offering_id']);
    }

    /** The reference is generated, so a value posted from elsewhere cannot claim an existing offering. */
    public function test_a_typed_reference_is_ignored_and_the_desk_mints_its_own(): void
    {
        $this->academicUser();

        $this->post('/admin/delivery/intake', $this->intakePayload() + ['external_offering_id' => 'DEMO-CSC101-2026-1'])
            ->assertRedirect('/admin/delivery')
            ->assertSessionHasNoErrors();
        $this->assertSame(4, Offering::count());
        $this->assertSame('B', Offering::whereExternalOfferingId('DEMO-CSC102-2027-B')->sole()->section);
        $this->assertSame(1, Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->count());
    }

    public function test_the_section_is_chosen_from_the_institutional_labels_and_must_be_free(): void
    {
        $this->academicUser();
        $payload = [
            'curriculum_course_id' => CurriculumCourse::whereHas('course', fn ($q) => $q->where('code', 'DEMO-CSC101'))->sole()->id,
            'semester_id' => Semester::where('position', 1)->sole()->id,
            'delivery_mode' => 'blended',
        ];

        $this->post('/admin/delivery/intake', $payload + ['section' => 'AB'])
            ->assertSessionHasErrors(['section' => 'Choose one of the institutional section labels.']);
        $this->post('/admin/delivery/intake', $payload + ['section' => 'A'])
            ->assertSessionHasErrors(['section' => 'This course section already exists in the selected semester.']);
        $this->assertSame(3, Offering::count());

        $this->post('/admin/delivery/intake', $payload + ['section' => 'B'])
            ->assertSessionHasNoErrors();
        $this->assertSame('B', Offering::whereExternalOfferingId('DEMO-CSC101-2026-B')->sole()->section);
    }

    public function test_the_roster_feed_replays_and_a_withdrawal_keeps_academic_history(): void
    {
        $this->academicUser();
        $enrolment = $this->published->enrolments()->whereHas('student', fn ($q) => $q->where('external_student_id', 'DEMO-ADA'))->sole();
        LessonProgress::forceCreate([
            'enrolment_id' => $enrolment->id,
            'module_id' => Module::where('offering_id', $this->published->id)->sole()->id,
            'last_seen' => now(),
            'completed_at' => now(),
        ]);

        $this->post('/admin/delivery/roster', ['feed' => $this->feedFile('registered', 3), 'offering' => 'DEMO-CSC101-2026-1'])
            ->assertRedirect('/admin/delivery')
            ->assertSessionHas('delivery_receipt', '1 enrolment records were reconciled for DEMO-CSC101-2026-1.');
        $this->assertSame(3, (int) $enrolment->fresh()->source_revision);

        $this->post('/admin/delivery/roster', ['feed' => $this->feedFile('registered', 3), 'offering' => 'DEMO-CSC101-2026-1'])
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC101-2026-1: the feed was replayed and nothing changed.');
        $this->assertSame(3, (int) $enrolment->fresh()->source_revision);

        $this->post('/admin/delivery/roster', ['feed' => $this->feedFile('withdrawn', 4), 'offering' => 'DEMO-CSC101-2026-1'])
            ->assertSessionHas('delivery_receipt', '1 enrolment records were reconciled for DEMO-CSC101-2026-1.');
        $this->assertSame('withdrawn', $enrolment->fresh()->status->value);
        $this->assertDatabaseHas('enrolments', ['id' => $enrolment->id]);
        $this->assertDatabaseHas('lesson_progress', ['enrolment_id' => $enrolment->id]);
        $this->assertSame(3, AuditLog::where('action', OfferingAuditAction::RosterFeedReconciled->value)->count());

        $this->post('/admin/delivery/roster', [
            'feed' => UploadedFile::fake()->createWithContent('bad.csv', "a,b,c,d\nx,y,z,w\n"),
            'offering' => 'DEMO-CSC101-2026-1',
        ])->assertSessionHasErrors('feed');
    }

    public function test_a_copy_prepares_the_empty_destination_and_refuses_one_that_is_teaching(): void
    {
        $user = $this->academicUser();
        $prepared = Module::where('offering_id', $this->published->id)->count();

        $this->post("/admin/delivery/{$this->published->id}/copy-structure", ['source_id' => $this->emptyNextTerm->id])
            ->assertSessionHasErrors('status');
        $this->assertNull($this->published->fresh()->copied_from);

        $this->post("/admin/delivery/{$this->emptyNextTerm->id}/copy-structure", ['source_id' => $this->published->id])
            ->assertRedirect('/admin/delivery')
            ->assertSessionHas(
                'delivery_receipt',
                $this->emptyNextTerm->external_offering_id.' was prepared with a copy of '.$this->published->external_offering_id.'.',
            );

        $this->assertSame($this->published->id, $this->emptyNextTerm->fresh()->copied_from);
        $this->assertSame($prepared, Module::where('offering_id', $this->emptyNextTerm->id)->count());
        $audit = AuditLog::where('action', OfferingAuditAction::StructureCopied->value)->sole();
        $this->assertSame('offerings:'.$this->emptyNextTerm->id, $audit->subject_key);
        $this->assertSame($user->id, $audit->actor_id);
        $this->assertSame($this->published->id, $audit->details['source_offering_id']);
        $this->assertSame($this->published->external_offering_id, $audit->details['source_reference']);
    }

    /** A format this build cannot move stays untriggerable: the exchange route answers with no path. */
    public function test_a_format_without_a_path_returns_not_found(): void
    {
        $this->academicUser();
        $this->getJson("/operations/courses/{$this->published->id}/export/common-cartridge")->assertNotFound();
    }

    /** @return array<string, string> */
    private function intakePayload(): array
    {
        return [
            'curriculum_course_id' => CurriculumCourse::whereHas('course', fn ($q) => $q->where('code', 'DEMO-CSC102'))->sole()->id,
            'semester_id' => Semester::where('position', 2)->sole()->id,
            'section' => 'B',
            'delivery_mode' => 'online',
        ];
    }

    private function feedFile(string $status, int $revision): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('registrations.csv', $this->feed($status, $revision));
    }

    private function feed(string $status, int $revision): string
    {
        return "student_id,status,revision\nDEMO-ADA,{$status},{$revision}\n";
    }
}
