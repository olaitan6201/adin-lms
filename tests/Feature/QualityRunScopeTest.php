<?php

namespace Tests\Feature;

use App\Enums\CurriculumStatus;
use App\Enums\OfferingStatus;
use App\Models\AcademicSession;
use App\Models\Curriculum;
use App\Models\CurriculumCourse;
use App\Models\Offering;
use App\Models\QualityRun;
use App\Models\Semester;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\BuildsQualityDesk;
use Tests\TestCase;

/**
 * The run header names the academic sessions its published offerings were read from, so the
 * covered sessions are counted once each and listed oldest first.
 */
final class QualityRunScopeTest extends TestCase
{
    use BuildsQualityDesk;
    use RefreshDatabase;

    public function test_the_scope_names_each_covered_session_once_from_the_oldest(): void
    {
        $this->signInQualityOfficer();
        $this->publishOffering('Later', 1);
        $this->publishOffering('Earlier', 8);
        $this->publishOffering('Earlier', 8);

        $this->post('/admin/qa/run')->assertRedirect();

        $this->assertStringStartsWith('Earlier and Later, ', QualityRun::sole()->scope);
    }

    public function test_the_covered_sessions_are_grouped_rather_than_distinctly_ordered(): void
    {
        $this->signInQualityOfficer();
        $this->publishOffering('Only', 1);
        $statements = [];
        DB::listen(function ($query) use (&$statements): void {
            // MySQL quotes identifiers with backticks and SQLite with double quotes, so the
            // recorded SQL is normalised to one quoting style before it is matched below.
            $statements[] = strtolower(str_replace('`', '"', (string) $query->sql));
        });

        $this->post('/admin/qa/run')->assertRedirect();

        $scoped = array_values(array_filter(
            $statements,
            fn (string $sql): bool => str_contains($sql, '"academic_sessions" as "session"'),
        ));
        $this->assertCount(1, $scoped);
        $this->assertStringNotContainsString('distinct', $scoped[0]);
        $this->assertStringContainsString('group by', $scoped[0]);
    }

    private function publishOffering(string $label, int $monthsAgo): void
    {
        $start = CarbonImmutable::now()->startOfMonth()->subMonths($monthsAgo);
        $session = AcademicSession::query()->where('label', $label)->first()
            ?? AcademicSession::forceCreate([
                'label' => $label,
                'starts_on' => $start,
                'ends_on' => $start->copy()->addMonths(9),
            ]);
        $semester = Semester::query()->where('session_id', $session->id)->first()
            ?? Semester::forceCreate([
                'session_id' => $session->id,
                'position' => 1,
                'starts_on' => $start,
                'ends_on' => $start->copy()->addMonths(4),
            ]);

        Offering::factory()->create([
            'curriculum_course_id' => $this->entry()->id,
            'semester_id' => $semester->id,
            'status' => OfferingStatus::Published,
            'section' => 'A1',
            'delivery_mode' => 'blended',
            'approved_by' => $this->qualityActor->id,
            'approved_at' => $start,
        ]);
    }

    /** A published offering only exists over an approved catalogue entry, which the schema enforces. */
    private function entry(): CurriculumCourse
    {
        return CurriculumCourse::factory()->create([
            'curriculum_id' => Curriculum::factory()->create(['status' => CurriculumStatus::Approved])->id,
        ]);
    }
}
