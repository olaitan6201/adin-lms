<?php

namespace Tests\Feature;

use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Student;
use App\Models\User;
use App\Services\Insights\AdminOverview;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * The local prototype campus seeds ordinary domain records only; the dashboard
 * derives the prototype's figures from those rows.
 */
final class PrototypeCampusSeederTest extends TestCase
{
    use RefreshDatabase;

    public function test_prototype_campus_seeds_once_and_the_overview_derives_its_figures(): void
    {
        $this->app->instance('env', 'local');
        $this->seed();
        $counts = [$this->counts()];
        $this->seed();

        $this->assertSame([1694, 79, 96], $counts[0]);
        $this->assertSame($counts[0], $this->counts());

        $overview = app(AdminOverview::class)->build(User::where('email', 'root@adin-u.test')->sole(), []);
        $this->assertSame(['1,694', '79', '96', '61%'], array_column($overview['tiles'], 'value'));
        $this->assertSame([118, 42, 24], array_column($overview['examinations']['bank'], 'value'));
        $exams = collect($overview['examinations']['exams']);
        $this->assertSame(['ACC301 mid-term', 'ACC302 final'], $exams->pluck('title')->all());
        $this->assertSame([68, 54], $exams->pluck('candidates')->all());

        $backup = collect($overview['service']['metrics'])->firstWhere('label', 'Backup verification pass rate');
        $this->assertSame('98.1 %', $backup['value']);
        $this->assertSame('warn', $backup['state']);
    }

    /** @return list<int> */
    private function counts(): array
    {
        return [Student::count(), Offering::where('status', 'published')->count(), Lecturer::count()];
    }
}
