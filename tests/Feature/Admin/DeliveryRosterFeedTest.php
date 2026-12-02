<?php

namespace Tests\Feature\Admin;

use App\Models\Enrolment;
use App\Models\Offering;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The delivery desk's roster feed is bound to the offering its operator picked from the scoped lookup,
 * so nobody types or remembers an identifier: the sheet the desk hands out names the same students the
 * desk will accept back, and a row that belongs to another offering never reaches it.
 */
final class DeliveryRosterFeedTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    private Offering $published;

    private Offering $other;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
        $this->published = Offering::whereExternalOfferingId('DEMO-CSC101-2026-1')->firstOrFail();
        $this->other = Offering::whereExternalOfferingId('DEMO-CSC102-2026-1')->firstOrFail();
    }

    public function test_the_feed_names_no_offering_the_operator_did_not_choose(): void
    {
        $this->academicUser();

        $this->post('/admin/delivery/roster', ['feed' => $this->sheet('registered', 7)])
            ->assertSessionHasErrors('offering');

        $this->post('/admin/delivery/roster', ['feed' => $this->sheet('registered', 7), 'offering' => 'DEMO-NOT-REGISTERED'])
            ->assertSessionHasErrors(['offering' => 'Choose the offering this feed belongs to from the register.']);

        $foreign = "student_id,offering_id,status,revision\nDEMO-ADA,DEMO-CSC102-2026-1,registered,7\n";
        $this->post('/admin/delivery/roster', [
            'feed' => UploadedFile::fake()->createWithContent('registrations.csv', $foreign),
            'offering' => 'DEMO-CSC101-2026-1',
        ])->assertSessionHasErrors(['feed' => 'Record 2: names DEMO-CSC102-2026-1 while this import is bound to DEMO-CSC101-2026-1.']);

        $this->assertSame(
            0,
            Enrolment::where('offering_id', $this->published->id)->where('source_revision', 7)->count(),
        );
        $this->assertSame(
            0,
            Enrolment::where('offering_id', $this->other->id)->where('source_revision', 7)->count(),
        );
    }

    /** The sheet the desk hands out is the feed its importer parses, so it can be returned unchanged. */
    public function test_the_offering_sheet_carries_the_enrolments_the_desk_already_reads(): void
    {
        $this->academicUser();
        $enrolled = Enrolment::where('offering_id', $this->published->id)
            ->with('student:id,external_student_id')
            ->orderBy('id')
            ->get()
            ->filter(fn (Enrolment $enrolment): bool => $enrolment->student !== null)
            ->values();
        $this->assertTrue($enrolled->isNotEmpty());

        $content = $this->get('/admin/delivery/roster/template?offering=DEMO-CSC101-2026-1')
            ->assertOk()
            ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
            ->getContent();
        $lines = array_values(array_filter(explode("\n", $content)));

        $this->assertSame('student_id,status,revision', $lines[0]);
        $this->assertCount($enrolled->count() + 1, $lines);

        foreach ($enrolled as $index => $enrolment) {
            $this->assertSame(
                "{$enrolment->student->external_student_id},{$enrolment->status->value},{$enrolment->source_revision}",
                $lines[$index + 1],
            );
        }

        $this->post('/admin/delivery/roster', [
            'feed' => UploadedFile::fake()->createWithContent('registrations.csv', $content),
            'offering' => 'DEMO-CSC101-2026-1',
        ])->assertRedirect('/admin/delivery')
            ->assertSessionHas('delivery_receipt', 'DEMO-CSC101-2026-1: the feed was replayed and nothing changed.');
    }

    /** A record identifier from the same lookup selects the sheet that the external reference selected. */
    public function test_the_sheet_also_answers_the_offering_identifier_a_lookup_hands_back(): void
    {
        $this->academicUser();
        $byCode = $this->get('/admin/delivery/roster/template?offering=DEMO-CSC101-2026-1')->getContent();

        $this->get('/admin/delivery/roster/template?offering='.$this->published->id)
            ->assertOk()
            ->assertContent($byCode);

        $this->get('/admin/delivery/roster/template?offering=DEMO-MISSING')->assertNotFound();
    }

    private function sheet(string $status, int $revision): UploadedFile
    {
        return UploadedFile::fake()->createWithContent(
            'registrations.csv',
            "student_id,status,revision\nDEMO-ADA,{$status},{$revision}\n",
        );
    }
}
