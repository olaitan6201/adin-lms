<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalProgrammes;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalProgrammeHydrationTest extends TestCase
{
    use BuildsPortalProgrammes, RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_programme_lands_in_both_registers_that_read_it(): void
    {
        $ledger = $this->publishProgrammes();

        $this->assertSame('Computer Science', DB::table('programmes')->where('code', 'BSC')->value('name'));
        $this->assertSame('Computer Science', DB::table('academic_programmes')->where('code', 'BSC')->value('name'));
        $this->assertSame(
            DB::table('departments')->where('code', 'CSC')->value('id'),
            DB::table('programmes')->where('code', 'BSC')->value('department_id')
        );
        $this->assertSame(1, $ledger->tables()['academic_programmes']['created']);
    }

    #[Test]
    public function a_level_lands_as_the_number_and_as_one_of_the_programmes_own(): void
    {
        $this->publishProgrammes();

        $this->assertSame(['100', '200'], DB::table('academic_levels')->orderBy('label')->pluck('label')->all());
        $level = DB::table('academic_programmes')->where('code', 'BSC')->value('id');
        $rows = DB::table('programme_levels')->where('academic_programme_id', $level)->orderBy('position')->get();

        $this->assertSame(['100', '200'], $rows->pluck('code')->all());
        $this->assertSame(['100 Level', '200 Level'], $rows->pluck('label')->all());
        $this->assertSame([1, 2], $rows->pluck('position')->all());
    }

    #[Test]
    public function a_pathway_published_without_a_track_waits_for_an_officer_to_name_one(): void
    {
        $ledger = $this->publishProgrammes();

        // A pathway cannot be recorded without a specialization and the view published no code, so the load
        // reports the gap rather than creating an upstream record to satisfy the column.
        $this->assertSame(0, DB::table('specializations')->count());
        $this->assertSame(0, DB::table('academic_pathways')->count());
        $this->assertStringContainsString(
            'publishes no track and portal.general_track names none, so the pathway is left unplaced',
            $this->exceptionAbout($ledger, 'programme_pathways BSC-DEFAULT'),
        );
    }

    #[Test]
    public function a_named_track_lands_the_pathway_that_published_no_code(): void
    {
        $this->publishProgrammes();
        $track = $this->holdTrack('CSC', 'GEN');
        $this->nameTrack('GEN');

        $second = $this->hydrate();

        $this->assertSame(1, $second->tables()['academic_pathways']['created']);
        $this->assertSame(1, DB::table('specializations')->count(), 'The load reads the track an officer holds and creates none.');
        $pathway = DB::table('academic_pathways')->sole();
        $this->assertSame($track, $pathway->specialization_id);
        $this->assertSame(DB::table('academic_programmes')->where('code', 'BSC')->value('id'), $pathway->academic_programme_id);
    }

    #[Test]
    public function a_track_the_pathway_names_itself_lands_without_any_default_mapping(): void
    {
        $this->publishProgrammes();
        $track = $this->holdTrack('CSC', 'CS-ADVANCED');
        $this->republishProgrammeRows('CS-ADVANCED');

        $second = $this->hydrate();

        $this->assertSame(1, $second->tables()['academic_pathways']['created']);
        $this->assertSame($track, DB::table('academic_pathways')->sole()->specialization_id);
    }

    #[Test]
    public function a_track_held_by_another_school_does_not_answer_this_programme(): void
    {
        $this->publishProgrammes();
        $this->anotherSchool();
        $this->holdTrack('MTH', 'GEN');
        $this->nameTrack('GEN');

        $second = $this->hydrate();

        // A track belongs to a school, so the same code held by another one is that school's answer rather than
        // this programme's, and the load names both codes rather than pointing the pathway at the wrong register.
        $this->assertSame(0, DB::table('academic_pathways')->count());
        $this->assertStringContainsString(
            'names the track GEN of CSC, which these registers do not hold',
            $this->exceptionAbout($second, 'programme_pathways BSC-DEFAULT'),
        );
    }

    #[Test]
    public function a_pathway_for_a_programme_the_feed_never_placed_is_reported(): void
    {
        $this->publishProgrammes();
        PortalFeed::insert('programme_pathways', [[
            'pathway_code' => 'MSC-DEFAULT',
            'programme_code' => 'MSC',
            'specialization_code' => null,
            'name' => 'General',
            'status' => 'active',
        ]]);

        $ledger = $this->hydrate();

        $this->assertSame(0, DB::table('academic_pathways')->count());
        $this->assertStringContainsString('no programme named MSC', $this->exceptionAbout($ledger, 'programme_pathways MSC-DEFAULT'));
    }

    /**
     * A level the institution numbers but has not yet sequenced inside the programme: the number is a directory
     * entry the rest of the registers resolve, so it stands and only the place in the programme is reported.
     */
    #[Test]
    public function a_level_published_without_its_place_in_the_programme_is_reported_rather_than_ranked(): void
    {
        PortalFeed::boot();
        $this->programmeRows();
        PortalFeed::republish('programme_levels', ['programme_code' => 'BSC', 'level_code' => '200'], ['position' => null]);

        $ledger = $this->hydrate();

        $programme = DB::table('academic_programmes')->where('code', 'BSC')->value('id');
        $this->assertSame(['100'], DB::table('programme_levels')->where('academic_programme_id', $programme)->pluck('code')->all());
        $this->assertStringContainsString(
            'publishes no position, so the row is left unplaced',
            $this->exceptionAbout($ledger, 'programme_levels BSC/200'),
        );
    }

    #[Test]
    public function a_replay_adds_nothing_to_the_programme_registers(): void
    {
        $this->publishProgrammes();

        $second = $this->hydrate();

        $this->assertSame(0, $second->totals()['created']);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(1, DB::table('academic_programmes')->count());
        $this->assertSame(2, DB::table('programme_levels')->count());
    }

    #[Test]
    public function the_owning_school_the_portal_names_moves_a_programme_held_under_another(): void
    {
        $this->publishProgrammes();
        $this->holdTrack('CSC', 'GEN');
        $this->nameTrack('GEN');
        $programme = DB::table('programmes')->where('code', 'BSC')->sole();
        DB::table('programmes')->where('id', $programme->id)->update([
            'department_id' => $this->anotherSchool(),
            'updated_at' => now(),
        ]);

        $ledger = $this->hydrate();

        // Which school owns a programme is institutional master data the portal keeps, not a shape a desk gave
        // a record of its own, so the feed corrects the one column and leaves the code every plan hangs off.
        $this->assertSame(
            DB::table('departments')->where('code', 'CSC')->value('id'),
            DB::table('programmes')->where('code', 'BSC')->value('department_id')
        );
        $this->assertSame(1, $ledger->tables()['programmes']['updated']);
        $this->assertSame(0, $ledger->totals()['refused']);
        $this->assertSame(1, AuditLog::where('action', PortalFeedAuditAction::Corrected->value)
            ->where('subject_key', AuditLog::key('programmes', $programme->id))
            ->count());
    }
}
