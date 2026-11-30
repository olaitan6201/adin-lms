<?php

namespace Tests\Feature\Assessment;

use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradebookPublication;
use App\Models\GradingPolicy;
use App\Models\User;
use App\Services\Assessment\PublishGradebookResults;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Two officers publishing the same sheet at once. On PostgreSQL the gradebook row lock taken by
 * PublishGradebookResults (the same lock ModerateResult and GradeCalculation take) serialises the
 * writers; here the unique (gradebook_id, version) pin proves the losing transaction can never
 * leave a second version or a half-released sheet regardless of engine.
 */
class GradebookPublishRaceTest extends TestCase
{
    public function test_two_connections_publishing_together_version_the_sheet_once(): void
    {
        if (! function_exists('pcntl_fork')) {
            $this->markTestSkipped('Concurrent test requires pcntl.');
        }
        $path = tempnam(sys_get_temp_dir(), 'gradebook-publish-');
        config([
            'database.default' => 'race',
            'database.connections.race' => [
                'driver' => 'sqlite',
                'database' => $path,
                'foreign_key_constraints' => true,
                'busy_timeout' => 5000,
            ],
        ]);
        try {
            $this->artisan('migrate', ['--database' => 'race', '--force' => true])->assertSuccessful();
            [$book, $first, $second, $officer] = $this->approvedSheet();
            DB::purge('race');
            [$parent, $child] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, 0);
            $pid = pcntl_fork();
            $this->assertGreaterThanOrEqual(0, $pid);
            if ($pid === 0) {
                fclose($parent);
                fread($child, 1);
                $outcome = $this->attemptPublish($book->id, $officer->id);
                fwrite($child, $outcome);
                fclose($child);
                exit(0);
            }

            fclose($child);
            fwrite($parent, '1');
            $mine = $this->attemptPublish($book->id, $officer->id);
            $theirs = stream_get_contents($parent);
            fclose($parent);
            pcntl_waitpid($pid, $status);

            $this->assertSame(1, GradebookPublication::where('gradebook_id', $book->id)->count());
            $this->assertSame(1, GradebookPublication::sole()->version);
            $this->assertCount(1, array_filter([$mine, $theirs], fn (string $outcome): bool => $outcome === 'ok'));
            $this->assertNotNull($first->refresh()->published_at);
            $this->assertNotNull($second->refresh()->published_at);
            $this->assertSame(2, GradebookPublication::sole()->results);
        } finally {
            DB::purge('race');
            unlink($path);
        }
    }

    /** @return array{0: Gradebook, 1: Grade, 2: Grade, 3: User} */
    private function approvedSheet(): array
    {
        $member = Enrolment::factory()->create();
        $officer = User::factory()->create();
        $policy = GradingPolicy::forceCreate([
            'name' => 'Race',
            'version' => 1,
            'rounding_rule' => 'half_up',
        ]);
        $book = Gradebook::forceCreate([
            'offering_id' => $member->offering_id,
            'policy_id' => $policy->id,
        ]);
        $first = $this->approve($member->id, $policy->id, $officer->id, '70', 'B');
        $second = $this->approve(Enrolment::factory()->create(['offering_id' => $member->offering_id])->id, $policy->id, $officer->id, '85', 'A');

        return [$book, $first, $second, $officer];
    }

    private function approve(string $enrolment, string $policy, string $officer, string $total, string $grade): Grade
    {
        return Grade::forceCreate([
            'enrolment_id' => $enrolment,
            'policy_id' => $policy,
            'revision' => 1,
            'total_percent' => $total,
            'grade' => $grade,
            'moderated_by' => $officer,
            'moderated_at' => now(),
            'moderation_status' => 'approved',
            'moderation_note' => 'Checked',
            'approved_by' => $officer,
            'approved_at' => now(),
        ]);
    }

    private function attemptPublish(string $book, string $officer): string
    {
        try {
            app(PublishGradebookResults::class)->run(Gradebook::find($book), User::find($officer));

            return 'ok';
        } catch (\Throwable) {
            return 'blocked';
        }
    }
}
