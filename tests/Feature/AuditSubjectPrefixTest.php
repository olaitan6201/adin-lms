<?php

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use LogicException;
use Tests\TestCase;

/**
 * The trail is the institution's own copy of who changed what, so unifying its subject prefixes has
 * to move every entry onto the table that stores the record while keeping the entry itself intact.
 */
class AuditSubjectPrefixTest extends TestCase
{
    use RefreshDatabase;

    /** @var array<string, string> the prefix writers used to spell, and the table it names */
    private const RENAMES = [
        'user' => 'users',
        'student' => 'students',
        'lecturer' => 'lecturers',
        'offering' => 'offerings',
        'session' => 'auth_sessions',
        'post' => 'posts',
        'study-group' => 'study_groups',
    ];

    public function test_legacy_prefixes_are_rewritten_onto_the_table_that_stores_the_record(): void
    {
        $expected = [];
        foreach (self::RENAMES as $prefix => $table) {
            $record = (string) Str::uuid();
            $this->trail($prefix.':'.$record, 'legacy');
            $expected[] = $table.':'.$record;
        }
        sort($expected);

        $this->migration()->up();

        $this->assertSame($expected, $this->keys('legacy'));
    }

    public function test_the_rewrite_keeps_every_other_field_of_a_moved_entry(): void
    {
        $actor = User::factory()->create();
        $record = (string) Str::uuid();
        $at = now()->subMinute(9);
        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => 'user:'.$record,
            'action' => 'account.provisioned',
            'occurred_at' => $at,
            'details' => ['reason' => 'provisioned by hand'],
        ]);

        $this->migration()->up();

        $entry = AuditLog::where('action', 'account.provisioned')->sole();
        $this->assertSame('users:'.$record, $entry->subject_key);
        $this->assertSame($actor->id, $entry->actor_id);
        $this->assertSame($at->toIso8601String(), $entry->occurred_at->toIso8601String());
        $this->assertSame('provisioned by hand', $entry->details['reason']);
    }

    public function test_subjects_that_already_resolve_or_name_no_row_are_left_alone(): void
    {
        $keys = [
            'attendance:'.Str::uuid()->toString(),
            'classes:'.Str::uuid()->toString(),
            'users:'.Str::uuid()->toString(),
            'quality_runs:'.Str::uuid()->toString(),
            'feed:registrations',
            'branding.identity',
            'DRILL-02',
        ];
        foreach ($keys as $key) {
            $this->trail($key, 'kept');
        }
        sort($keys);

        $this->migration()->up();

        $this->assertSame($keys, $this->keys('kept'));
    }

    public function test_the_rewrite_can_be_replayed_after_a_partial_run(): void
    {
        $record = (string) Str::uuid();
        $this->trail('session:'.$record, 'replay');
        $migration = $this->migration();

        $migration->up();
        $migration->up();

        $this->assertSame(['auth_sessions:'.$record], $this->keys('replay'));
    }

    public function test_rollback_refuses_to_split_the_unified_prefixes_again(): void
    {
        try {
            $this->migration()->down();
            $this->fail('Expected a forward-only migration.');
        } catch (LogicException $error) {
            $this->assertStringContainsString('forward-only', $error->getMessage());
        }
    }

    private function trail(string $key, string $marker): void
    {
        AuditLog::forceCreate([
            'actor_id' => null,
            'subject_key' => $key,
            'action' => 'unification.'.$marker,
            'occurred_at' => now(),
        ]);
    }

    /** @return list<string> */
    private function keys(string $marker): array
    {
        $keys = AuditLog::where('action', 'unification.'.$marker)->pluck('subject_key')->all();
        sort($keys);

        return array_values($keys);
    }

    private function migration(): object
    {
        return require database_path('migrations/2026_11_30_154513_unify_audit_subject_prefixes.php');
    }
}
