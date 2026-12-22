<?php

namespace Tests\Feature\Portal;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\Support\BuildsPortalCatalogue;
use Tests\Support\BuildsPortalDelivery;
use Tests\Support\PortalFeed;
use Tests\TestCase;

/**
 * The identity an institutional account proves for a learner, handed to the person who binds it.
 *
 * `students.user_id` decides which sign-in is that learner's, and the operations rule for identity mappings bars
 * reading a match off an e-mail address, so a feed cannot write it: a link set down on the portal's word is a
 * link nobody is answerable for. The pass instead reports the link in the shape `roster:link` takes, which is how
 * the evidence arrives at a desk rather than being dropped for want of a column to sit in. An account the
 * directory says is disabled, or one that carries no verification time, is proof of nothing and is reported as
 * that rather than handed over as a binding.
 */
final class PortalAccountHydrationTest extends TestCase
{
    use BuildsPortalCatalogue;
    use BuildsPortalDelivery;
    use RefreshDatabase;

    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    #[Test]
    public function a_verified_account_is_handed_to_the_command_that_binds_it(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', 'enabled', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'the portal verifies a.bello@adin.test at 2026-11-30 14:02:00',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
        $this->assertStringContainsString(
            'roster:link STU-000001 <account id>',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
        $this->assertNull($this->bound('STU-000001'));
    }

    #[Test]
    public function an_account_the_directory_has_disabled_is_reported_as_proof_of_nothing(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', 'disabled', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'a.bello@adin.test is disabled, so the learner is left unbound',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
        $this->assertCount(1, $this->refusalsFor($ledger, 'student_account_links STU-000001'));
    }

    #[Test]
    public function an_account_the_export_leaves_the_standing_of_blank_is_named_as_unpublished(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', '', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();

        // A cell published blank is an empty string rather than nothing, and the sentence an officer reads has to
        // say the directory recorded no standing instead of quoting an empty one.
        $this->assertStringContainsString(
            'a.bello@adin.test is unpublished, so the learner is left unbound',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
    }

    #[Test]
    public function an_enabled_account_that_carries_no_verification_time_names_no_identity(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', 'enabled');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'is enabled but never verified',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
    }

    #[Test]
    public function a_row_naming_no_account_is_reported_as_nothing_to_verify(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', null, 'enabled', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'names no directory account',
            $this->exceptionAbout($ledger, 'student_account_links STU-000001'),
        );
    }

    #[Test]
    public function a_learner_the_people_pass_has_not_placed_is_reported_by_the_reference_that_failed(): void
    {
        $this->publishDelivery();
        $this->link('STU-999999', 'z.nobody@adin.test', 'enabled', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();

        $this->assertStringContainsString(
            'names students STU-999999, which the feed has not placed',
            $this->exceptionAbout($ledger, 'student_account_links STU-999999'),
        );
    }

    #[Test]
    public function an_address_that_matches_an_account_here_binds_nothing_because_a_feed_does_not_read_matches_off_addresses(): void
    {
        $this->publishDelivery();
        $stranger = User::factory()->create(['email' => 'a.bello@adin.test']);
        $this->link('STU-000001', 'a.bello@adin.test', 'enabled', '2026-11-30 14:02:00');

        $ledger = $this->publishDelivery();
        $claim = $this->exceptionAbout($ledger, 'student_account_links STU-000001');

        $this->assertNull($this->bound('STU-000001'), 'An address two people can hold is not an identity.');
        $this->assertStringNotContainsString((string) $stranger->id, $claim, 'The claim names the account the portal row carries, not a directory row it reached.');
        $this->assertSame(1, DB::table('users')->where('email', 'a.bello@adin.test')->count(), 'The pass hands a link over rather than provisioning an account for it.');
    }

    #[Test]
    public function a_preview_reports_the_link_and_leaves_every_learner_unbound(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', 'enabled', '2026-11-30 14:02:00');

        $preview = $this->publishDelivery(false);
        $loaded = $this->publishDelivery();

        $this->assertSame($this->refusalsFor($loaded, 'student_account_links'), $this->refusalsFor($preview, 'student_account_links'));
        $this->assertNull($this->bound('STU-000001'));
    }

    #[Test]
    public function a_replay_hands_the_same_link_over_until_a_person_binds_it(): void
    {
        $this->publishDelivery();
        $this->link('STU-000001', 'a.bello@adin.test', 'enabled', '2026-11-30 14:02:00');
        $first = $this->publishDelivery();
        $sealed = $this->trail();

        $again = $this->publishDelivery();

        $this->assertSame($this->refusalsFor($first, 'student_account_links'), $this->refusalsFor($again, 'student_account_links'));
        $this->assertSame($sealed, $this->trail());
        $this->assertNull($this->bound('STU-000001'));
    }

    /**
     * The portal's own record of the account a learner signs in with.
     */
    private function link(string $code, ?string $account, string $state, ?string $verified = null): void
    {
        PortalFeed::insert('student_account_links', [[
            'student_code' => $code,
            'directory_account' => $account,
            'institutional_email' => $account,
            'oidc_issuer' => 'https://login.adin.test',
            'oidc_subject' => 'sub-'.strtolower($code),
            'authentication_status' => $state,
            'last_verified_at' => $verified,
        ]]);
    }

    private function bound(string $code): ?string
    {
        return DB::table('students')->where('external_student_id', $code)->value('user_id');
    }
}
