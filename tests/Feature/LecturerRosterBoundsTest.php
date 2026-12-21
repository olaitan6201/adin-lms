<?php

namespace Tests\Feature;

use App\Models\Enrolment;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use App\Services\Lecturer\WorkspaceRoster;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

final class LecturerRosterBoundsTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_preview_reads_five_ordered_learners_and_preserves_the_full_roster(): void
    {
        $offering = Offering::factory()->create();
        foreach (range(12, 1) as $number) {
            Enrolment::factory()->create([
                'offering_id' => $offering->id,
                'student_id' => Student::factory()->create([
                    'user_id' => User::factory()->create(['full_name' => sprintf('Learner %02d', $number)]),
                ]),
            ]);
        }
        DB::enableQueryLog();
        $preview = app(WorkspaceRoster::class)->students($offering, 0);
        $queries = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $this->assertSame(12, $preview['total']);
        $this->assertCount(5, $preview['rows']);
        $this->assertSame('Learner 01', $preview['rows'][0]['name']);
        $this->assertSame('Learner 05', $preview['rows'][4]['name']);
        $rosterRead = $queries->first(fn (string $query): bool => str_contains($query, 'from "enrolments"') && ! str_contains($query, 'count('));
        $this->assertStringContainsString('limit 5', $rosterRead);
        $full = app(WorkspaceRoster::class)->roster($offering, 0);
        $this->assertSame(12, $full['total']);
        $this->assertCount(12, $full['rows']);
    }
}
