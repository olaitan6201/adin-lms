<?php

namespace Tests\Feature;

use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\Semester;
use App\Models\TeachingAllocation;
use App\Models\User;
use App\Services\Academics\OfferingLifecycle;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use Tests\Support\GateBank;
use Tests\TestCase;

#[Group('row-lock')]
final class OfferingPublicationLockTest extends TestCase
{
    use GateBank;

    public function test_preparation_and_publication_wait_for_the_curriculum_placement(): void
    {
        $this->openGateDatabase();
        $actor = User::factory()->create();
        $entry = CurriculumCourse::factory()->create(['curriculum_id' => Curriculum::factory()->create(['status' => 'approved'])->id]);
        $data = ['curriculum_course_id' => $entry->id, 'semester_id' => Semester::factory()->create()->id,
            'section' => 'A', 'delivery_mode' => 'online'];
        $offering = Offering::factory()->create($data);
        TeachingAllocation::factory()->create(['offering_id' => $offering->id]);
        $lifecycle = app(OfferingLifecycle::class);

        foreach (['prepare', 'publish'] as $action) {
            $holder = DB::connection(self::HOLDER);
            $holder->beginTransaction();
            $holder->table('curriculum_courses')->where('id', $entry->id)->lockForUpdate()->first();
            DB::statement("set lock_timeout = '500ms'");
            try {
                $lifecycle->change($offering, $action, $action === 'prepare' ? $data : [], $actor);
                $this->fail('The delivery write answered while another connection held its curriculum placement.');
            } catch (QueryException $error) {
                $this->assertStringContainsString('canceling statement due to lock timeout', $error->getMessage());
            } finally {
                $holder->rollBack();
                DB::statement('set lock_timeout = 0');
            }

            $this->assertSame('draft', $offering->refresh()->status->value);
            $this->assertDatabaseCount('audit_logs', 0);
            $lifecycle->change($offering, $action, $action === 'prepare' ? $data : [], $actor);
        }

        $this->assertSame('published', $offering->refresh()->status->value);
        $this->assertDatabaseHas('audit_logs', ['subject_key' => 'offerings:'.$offering->id, 'action' => 'delivery.offering.published']);
    }
}
