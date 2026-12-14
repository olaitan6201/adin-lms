<?php

namespace Tests\Feature\Portal;

use App\Enums\PortalFeedAuditAction;
use App\Models\AuditLog;
use App\Services\Portal\PortalHydration;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\PortalFeed;
use Tests\TestCase;

final class PortalProgrammeHydrationTest extends TestCase
{
    use RefreshDatabase;

    private bool $published = false;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_programme_lands_in_both_registers_that_read_it(): void
    {
        $ledger = $this->publish();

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
        $this->publish();

        $this->assertSame(['100', '200'], DB::table('academic_levels')->orderBy('label')->pluck('label')->all());
        $level = DB::table('academic_programmes')->where('code', 'BSC')->value('id');
        $rows = DB::table('programme_levels')->where('academic_programme_id', $level)->orderBy('position')->get();

        $this->assertSame(['100', '200'], $rows->pluck('code')->all());
        $this->assertSame(['100 Level', '200 Level'], $rows->pluck('label')->all());
        $this->assertSame([1, 2], $rows->pluck('position')->all());
    }

    #[Test]
    public function a_pathway_with_no_specialization_is_given_its_departments_general_track(): void
    {
        $ledger = $this->publish();

        $track = DB::table('specializations')->sole();
        $this->assertSame('GEN', $track->code);
        $this->assertSame('General track', $track->name);
        $this->assertSame(DB::table('departments')->where('code', 'CSC')->value('id'), $track->department_id);
        $this->assertSame(1, $ledger->tables()['academic_pathways']['created']);

        $pathway = DB::table('academic_pathways')->sole();
        $this->assertSame($track->id, $pathway->specialization_id);
        $this->assertSame(DB::table('academic_programmes')->where('code', 'BSC')->value('id'), $pathway->academic_programme_id);
    }

    #[Test]
    public function a_pathway_for_a_programme_the_feed_never_placed_is_reported(): void
    {
        $this->publish();
        PortalFeed::insert('programme_pathways', [[
            'pathway_code' => 'MSc-DEFAULT',
            'programme_code' => 'MSC',
            'specialization_code' => null,
            'name' => 'General',
            'status' => 'active',
        ]]);

        $ledger = $this->hydrate();

        $this->assertSame(1, DB::table('academic_pathways')->count());
        $this->assertStringContainsString('no programme named MSC', $this->exceptionAbout($ledger, 'programme_pathways MSc-DEFAULT'));
    }

    #[Test]
    public function a_demo_track_under_another_department_stays_alongside_the_feeds_own(): void
    {
        $this->publish();
        $demo = $this->placeDemoDepartmentHoldingAGeneralTrack();

        $second = $this->hydrate();

        $this->assertSame(2, DB::table('specializations')->count());
        $this->assertSame('General Studies track', DB::table('specializations')->where('department_id', $demo)->value('name'));
        $this->assertSame(0, $second->tables()['specializations']['created']);
    }

    #[Test]
    public function a_replay_adds_nothing_to_the_programme_registers(): void
    {
        $this->publish();

        $second = $this->hydrate();

        $this->assertSame(0, $second->totals()['created']);
        $this->assertSame(0, $second->totals()['updated']);
        $this->assertSame(1, DB::table('academic_programmes')->count());
        $this->assertSame(2, DB::table('programme_levels')->count());
    }

    #[Test]
    public function the_owning_school_the_portal_names_moves_a_programme_held_under_another(): void
    {
        $this->publish();
        $programme = DB::table('programmes')->where('code', 'BSC')->sole();
        DB::table('programmes')->where('id', $programme->id)->update([
            'department_id' => $this->another_school(),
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

    /**
     * A school these registers hold locally that the published feed says owns nothing, which is what makes a
     * move observable rather than a no-op.
     */
    private function another_school(): string
    {
        $id = (string) str()->uuid7();
        $faculty = (string) DB::table('faculties')->where('code', 'FOC')->value('id');
        DB::table('departments')->insert([
            'id' => $id,
            'faculty_id' => $faculty,
            'code' => 'MTH',
            'name' => 'Mathematics',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $id;
    }

    private function publish(): PortalHydrationLedger
    {
        PortalFeed::boot();
        if (! $this->published) {
            $this->published = true;
            $this->rows();
        }

        return $this->hydrate();
    }

    private function rows(): void
    {
        PortalFeed::insert('faculties', [['faculty_code' => 'FOC', 'name' => 'Computing', 'status' => 'active']]);
        PortalFeed::insert('departments', [['department_code' => 'CSC', 'faculty_code' => 'FOC', 'name' => 'Computer Science', 'status' => 'active']]);
        PortalFeed::insert('programmes', [[
            'programme_code' => 'BSC',
            'title' => 'Computer Science',
            'owning_faculty_code' => 'FOC',
            'owning_department_code' => 'CSC',
            'status' => 'active',
        ]]);
        PortalFeed::insert('programme_levels', [
            ['programme_code' => 'BSC', 'level_code' => '100', 'label' => '100 Level', 'position' => 1, 'status' => 'active'],
            ['programme_code' => 'BSC', 'level_code' => '200', 'label' => '200 Level', 'position' => 2, 'status' => 'active'],
        ]);
        PortalFeed::insert('programme_pathways', [[
            'pathway_code' => 'BSC-DEFAULT',
            'programme_code' => 'BSC',
            'specialization_code' => null,
            'name' => 'General',
            'status' => 'active',
        ]]);
    }

    /**
     * @return string the identifier of a department the demo registers own, with the track under it
     */
    private function placeDemoDepartmentHoldingAGeneralTrack(): string
    {
        $faculty = (string) str()->uuid7();
        $department = (string) str()->uuid7();
        DB::table('faculties')->insert(['id' => $faculty, 'code' => 'DEMO-SCI', 'name' => 'Demo Science', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('departments')->insert(['id' => $department, 'faculty_id' => $faculty, 'code' => 'DEMO-CSC', 'name' => 'Demo Computing', 'created_at' => now(), 'updated_at' => now()]);
        DB::table('specializations')->insert([
            'id' => (string) str()->uuid7(),
            'department_id' => $department,
            'code' => 'GEN',
            'name' => 'General Studies track',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $department;
    }

    private function hydrate(bool $writes = true): PortalHydrationLedger
    {
        return app(PortalHydration::class)->run($writes);
    }

    private function exceptionAbout(PortalHydrationLedger $ledger, string $subject): string
    {
        foreach ($ledger->exceptions() as $reason) {
            if (str_contains($reason, $subject)) {
                return $reason;
            }
        }

        $this->fail('No reported exception names '.$subject.'.');
    }
}
