<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * What the directory export costs to walk, and what it refuses to hold in memory.
 *
 * The sheet used to be built by hydrating every matched account, every role grant and every access scope at once, so
 * an institution-wide export grew its memory with the register and asked one lookup to name every account id it had
 * found. It now walks the register a page at a time, keyed on the email the sheet is ordered by.
 */
final class PeopleDeskExportBoundsTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_the_export_walks_the_register_in_pages_rather_than_holding_it(): void
    {
        $this->academicUser('super_admin');
        $cohort = $this->register(501);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $content = $this->get('/admin/people/export?q=bounded-export')->assertOk()->streamedContent();
        $reads = collect(DB::getQueryLog())->pluck('query');
        DB::disableQueryLog();

        $pages = (int) ceil($cohort / 500);
        $this->assertSame($pages, $reads->filter(fn (string $q): bool => $this->isPage($q))->count());
        foreach ($reads->filter(fn (string $q): bool => str_starts_with($q, 'select * from "users"')) as $read) {
            $this->assertStringContainsString('limit', $read, 'No account read may be unbounded.');
        }

        // The sheet is complete and ordered across the page boundary, and the audit still counts the whole cohort.
        $this->assertSame($cohort, $this->lines($content));
        $this->assertStringContainsString('bounded-export-0001@example.test', $content);
        $this->assertStringContainsString('bounded-export-0501@example.test', $content);
        $this->assertSame($cohort, AuditLog::where('action', 'directory.exported')->sole()->details['rows']);
    }

    public function test_the_signed_in_lookup_names_one_page_of_accounts_at_a_time(): void
    {
        $this->academicUser('super_admin');
        $this->register(501);

        DB::enableQueryLog();
        DB::flushQueryLog();
        $this->get('/admin/people/export?q=bounded-export')->assertOk()->streamedContent();
        $elapsed = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn (string $q): bool => str_contains($q, 'max(last_seen)'));
        DB::disableQueryLog();

        $this->assertSame(2, $elapsed->count(), 'One signed-in read per page, not one for the whole register.');
        foreach ($elapsed as $read) {
            $this->assertLessThanOrEqual(500, substr_count($read, '?'), 'A lookup must never name more ids than it can hold.');
        }
    }

    /** A directory of accounts whose emails sort in the order they were made. @return int the cohort size */
    private function register(int $count): int
    {
        User::factory()
            ->count($count)
            ->sequence(fn ($sequence): array => ['email' => sprintf('bounded-export-%04d@example.test', $sequence->index + 1)])
            ->create();

        return $count;
    }

    /** @return int the data rows the sheet wrote, excluding its header */
    private function lines(string $content): int
    {
        return max(substr_count(trim($content), "\n"), 0);
    }

    private function isPage(string $query): bool
    {
        return str_contains($query, 'from "users"')
            && str_contains($query, 'order by "email" asc')
            && str_contains($query, 'limit 500');
    }
}
