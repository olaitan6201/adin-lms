<?php

namespace Tests\Feature;

use App\Services\Academics\AcademicNavigation;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\BuildsLecturerGradebook;
use Tests\TestCase;

class LecturerGradebookPanelsTest extends TestCase
{
    use BuildsLecturerGradebook;
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
    }

    public function test_the_weights_panel_reads_the_components_the_sheet_is_marked_under(): void
    {
        $fixture = $this->gradebookFixture();
        $policy = $this->openGradebook($fixture['user'], $fixture['offering']->id)['policy'];

        $this->assertSame('v1', $policy['version']);
        $this->assertSame('half_up', $policy['rounding']);
        $this->assertSame('100%', $policy['total']);
        $this->assertSame(
            ['Assignments and quizzes', 'Participation', 'Mid-term', 'Practical', 'Final'],
            array_column($policy['components'], 'title'),
        );
        $this->assertSame(['20', '10', '20', '10', '40'], array_column($policy['components'], 'weight'));
        $this->assertSame([true, true, true, true, true], array_column($policy['components'], 'enabled'));
        $this->assertSame(
            ['20', '10', '20', '10', '40'],
            array_map(fn (array $component): string => $component['members'][0]['maximum'], $policy['components']),
        );
        $this->assertSame(
            ['A' => '75 - 100', 'B' => '60 - 74', 'C' => '50 - 59', 'F' => '0 - 49'],
            array_column($policy['boundaries'], 'range', 'grade'),
        );
    }

    public function test_the_history_keeps_every_revision_with_its_author_and_reason(): void
    {
        $fixture = $this->gradebookFixture();
        $history = $this->openGradebook($fixture['user'], $fixture['offering']->id)['history'];

        $this->assertCount(7, $history);
        $this->assertSame('Register recounted.', $history[0]['reason']);
        $this->assertSame('Amara Okeke', $history[0]['who']);
        $this->assertSame('Participation · ACC/003: 7 → 8', $history[0]['change']);
        $this->assertSame('Register checked.', $history[1]['reason']);
        $this->assertSame('Participation · ACC/003: new → 7', $history[1]['change']);
        $this->assertSame('Registered at the desk.', $history[6]['reason']);
    }

    public function test_the_release_panel_reports_what_is_still_waiting(): void
    {
        $fixture = $this->gradebookFixture();
        $data = $this->openGradebook($fixture['user'], $fixture['offering']->id);

        $this->assertSame('awaiting_approval', $data['release']['state']);
        $this->assertSame(4, $data['release']['learners']);
        $this->assertSame(2, $data['release']['awaiting']);
        $this->assertSame(1, $data['release']['unreleased']);
        $this->assertNull($data['release']['published']);
        $this->assertSame(['mark' => true, 'publish' => false], $data['capabilities']);
    }

    public function test_the_offering_lookup_is_scoped_to_the_lecturers_allocations(): void
    {
        $fixture = $this->gradebookFixture();
        $this->withSession(['security.mfa_user' => $fixture['user']->id])
            ->actingAs($fixture['user']->fresh())
            ->get('/lecturer/gradebook/offerings?q=ACC302')
            ->assertOk()
            ->assertJsonPath('options.0.value', $fixture['offering']->external_offering_id)
            ->assertJsonPath('options.0.record', $fixture['offering']->id)
            ->assertJsonPath('options.0.label', 'ACC302 · Financial Accounting');

        $this->get('/lecturer/gradebook/offerings?q=ENG210')->assertOk()->assertJsonCount(0, 'options');
    }

    public function test_academic_navigation_opens_the_gradebook_through_the_offering_picker(): void
    {
        $fixture = $this->gradebookFixture();
        $links = app(AcademicNavigation::class)->forUser($fixture['user']->fresh());
        $gradebook = collect($links)->firstWhere('label', 'Gradebook');

        $this->assertSame('/lecturer/gradebook', $gradebook['href']);
        $this->assertSame('chart', $gradebook['icon']);
        $this->assertSame([
            'param' => 'offering',
            'lookup' => '/lecturer/gradebook/offerings',
            'template' => '/lecturer/gradebook/{offering}',
        ], $gradebook['picker']);
    }
}
