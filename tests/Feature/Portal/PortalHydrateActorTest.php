<?php

namespace Tests\Feature\Portal;

use App\Models\AuditLog;
use App\Models\User;
use App\Services\Portal\PortalHydrationLedger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\RunsPortalHydration;
use Tests\TestCase;

/**
 * Who an unattended load is filed under, and which names it refuses.
 *
 * The reconciliation trail is the only account a person later has of a nightly load, and a row written by a
 * schedule has no session to point back at. `--actor` is how an operator says who authorised that run; the load
 * itself stays feed-driven, so naming an account moves the filing and grants nothing. A mistyped identifier is
 * refused before a row is read, because a trail with an empty actor column reads as a load nobody authorised.
 */
final class PortalHydrateActorTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;
    use RunsPortalHydration;

    #[Test]
    public function a_named_account_files_the_reconciliations_the_load_wrote(): void
    {
        $this->stageFeed();
        $authoriser = User::factory()->create();

        $run = $this->hydrate(['--actor' => $authoriser->id]);

        $this->assertSame(0, $run['exit']);
        $filed = AuditLog::query()->where('subject_key', PortalHydrationLedger::SUBJECT)->get();
        $this->assertNotEmpty($filed, 'A load that moved records files reconciliations to name at all.');
        $this->assertSame([$authoriser->id], $filed->pluck('actor_id')->unique()->all());
    }

    #[Test]
    public function a_load_without_a_named_account_files_under_nobody_rather_than_an_impersonated_registrar(): void
    {
        $this->stageFeed();

        $run = $this->hydrate();

        $this->assertSame(0, $run['exit']);
        $this->assertGreaterThan(0, DB::table('offerings')->count());
        $this->assertSame([null], AuditLog::query()->where('subject_key', PortalHydrationLedger::SUBJECT)->pluck('actor_id')->unique()->all());
    }

    #[Test]
    public function an_identifier_no_account_holds_is_refused_before_the_feed_is_read(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--actor' => (string) Str::uuid()]);

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('No account holds that identifier.', $run['output']);
        $this->assertSame(0, DB::table('offerings')->count());
        $this->assertSame(0, AuditLog::count());
    }

    #[Test]
    public function a_role_name_is_answered_with_the_shape_an_account_is_named_by(): void
    {
        $this->stageFeed();

        $run = $this->hydrate(['--actor' => 'registrar']);

        $this->assertSame(1, $run['exit']);
        $this->assertStringContainsString('--actor=<account uuid>', $run['output']);
        $this->assertSame(0, AuditLog::count());
    }
}
