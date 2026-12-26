<?php

namespace Tests\Feature;

use App\Models\QualityCheckResult;
use App\Models\QualityFinding;
use App\Models\QualityRun;
use App\Models\User;
use App\Services\Quality\QualityDeskPage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\QueryLog;
use Tests\TestCase;

class QualityDeskBoundsTest extends TestCase
{
    use RefreshDatabase;

    public function test_checks_and_findings_keep_priority_with_database_bounded_reads(): void
    {
        $actor = User::factory()->create();
        $run = QualityRun::forceCreate(['sequence' => 1, 'scope' => 'All', 'state' => 'completed']);
        foreach (range(1, 30) as $number) {
            $state = $number > 20 ? 'fail' : ($number > 10 ? 'watch' : 'pass');
            QualityCheckResult::forceCreate([
                'run_id' => $run->id, 'check_code' => 'course_outline', 'state' => $state,
                'subject_key' => "course:$number", 'course_label' => "Course $number",
                'area' => 'Catalogue', 'rule' => 'Outline present', 'evidence' => 'Recorded',
            ]);
            QualityFinding::forceCreate([
                'check_code' => 'course_outline', 'subject_key' => "course:$number", 'title' => "Outline $number",
                'severity' => $number > 20 ? 'high' : 'low', 'state' => $number > 10 ? 'open' : 'resolved',
                'course_label' => "Course $number", 'owner_id' => $actor->id,
                'first_recorded_at' => now(), 'last_seen_at' => now(), 'last_run_id' => $run->id,
            ]);
        }
        DB::enableQueryLog();
        $desk = app(QualityDeskPage::class)->read($run, $actor);
        $queries = QueryLog::lines();
        DB::disableQueryLog();
        $this->assertCount(10, $desk['checks']);
        $this->assertSame(['fail'], array_values(array_unique(array_column($desk['checks'], 'state'))));
        $this->assertCount(10, $desk['findings']);
        $this->assertSame(['high'], array_values(array_unique(array_column($desk['findings'], 'severity'))));
        $this->assertSame(30, $desk['summary']['checksRun']);
        foreach (['quality_check_results', 'quality_findings'] as $table) {
            $query = collect($queries)->first(fn (array $entry): bool => str_contains($entry['query'], 'select * from "'.$table.'"'));
            $this->assertNotNull($query);
            $this->assertStringContainsString('limit 10', strtolower($query['query']));
        }
    }
}
