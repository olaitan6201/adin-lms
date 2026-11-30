<?php

namespace Tests\Feature\Operations;

use App\Enums\RoleCode;
use App\Models\Offering;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\Support\PrivacyDesk;
use Tests\TestCase;

/**
 * D-01: the data-protection desk resolves accounts and approval receipts through scoped server lookups,
 * so an officer selects a name from a result set instead of typing an identifier from memory.
 */
class PrivacyReferenceLookupTest extends TestCase
{
    use PrivacyDesk, RefreshDatabase;

    public function test_subject_lookup_requires_privacy_authority_and_names_accounts_instead_of_identifiers(): void
    {
        $subject = User::factory()->create(['full_name' => 'Grace Adebayo', 'email' => 'grace@example.test']);
        $this->actingAs(User::factory()->create())->getJson($this->subjects('Grace'))->assertForbidden();
        $this->operator(RoleCode::InstitutionalAdmin);
        $this->getJson($this->subjects('Grace'))->assertForbidden();
        $this->operator();
        $response = $this->getJson($this->subjects('Grace'));
        $response->assertOk()
            ->assertJsonPath('options.0.value', $subject->id)
            ->assertJsonPath('options.0.label', 'Grace Adebayo')
            ->assertJsonPath('options.0.description', 'grace@example.test · Active');
        $this->assertStringContainsString('no-store', (string) $response->headers->get('Cache-Control'));
        $this->getJson($this->subjects('G'))->assertOk()->assertExactJson(['options' => []]);
        $this->getJson($this->subjects('nobody'))->assertOk()->assertJsonPath('options', []);
        $this->getJson($this->subjects(str_repeat('a', 192)))->assertUnprocessable();
    }

    public function test_a_grant_that_is_not_institution_scoped_reaches_neither_the_lookup_nor_the_action(): void
    {
        $subject = User::factory()->create(['full_name' => 'Grace Adebayo']);
        $this->granting(RoleCode::Lecturer, Offering::factory()->create());
        $this->getJson($this->subjects('Grace'))->assertForbidden();
        $this->getJson($this->approvalsPath($subject->id, 'Export'))->assertForbidden();
        $this->postJson($this->approvePath($subject->id), ['operation' => 'export', 'reference' => 'CASE-SCOPE'])
            ->assertForbidden();
        $this->assertDatabaseCount('privacy_approval_receipts', 0);
    }

    public function test_subject_lookup_never_offers_the_signed_in_officer(): void
    {
        $officer = $this->operator();
        $officer->forceFill(['full_name' => 'Grace Adebayo', 'email' => 'grace@example.test'])->save();
        $this->getJson($this->subjects('Grace'))->assertOk()->assertJsonPath('options', []);
    }

    public function test_approval_lookup_lists_only_receipts_recorded_by_another_officer(): void
    {
        $subject = User::factory()->create(['full_name' => 'Grace Adebayo']);
        $approver = $this->operator();
        $receipt = $this->approval($subject->id, 'export', 'CASE-OWN');
        $this->approvals($subject, 'Export')->assertOk()->assertJsonPath('options', []);
        $executor = $this->operator();
        $response = $this->approvals($subject, 'Export');
        $response->assertOk()
            ->assertJsonPath('options.0.value', $receipt)
            ->assertJsonPath('options.0.label', 'Export account and consent · CASE-OWN');
        $this->assertStringStartsWith('Recorded by '.$approver->full_name, (string) $response->json('options.0.description'));
        $this->assertNotSame($approver->id, $executor->id);
    }

    public function test_approval_lookup_hides_spent_and_unrecognised_receipts(): void
    {
        $subject = User::factory()->create();
        $approver = $this->operator();
        $spent = $this->approval($subject->id, 'export', 'CASE-SPENT');
        $this->spend($spent, $approver);
        $this->receipt($subject->id, $approver->id, 'retired-operation', 'CASE-LEGACY');
        $this->acting($approver);
        $usable = $this->approval($subject->id, 'export', 'CASE-USABLE');
        $this->operator();
        $this->assertSame([$usable], array_column((array) $this->approvals($subject, 'Export')->json('options'), 'value'));
    }

    public function test_approval_lookup_hides_receipts_outside_the_approval_window(): void
    {
        $subject = User::factory()->create();
        $this->operator();
        $this->approval($subject->id, 'export', 'CASE-STALE');
        $this->travel(25)->hours();
        $this->operator();
        $this->approvals($subject, 'Export')->assertOk()->assertJsonPath('options', []);
    }

    public function test_approval_lookup_requires_privacy_authority_and_a_real_subject(): void
    {
        $subject = User::factory()->create();
        $this->actingAs($subject)->getJson($this->approvalsPath($subject->id, 'Export'))->assertForbidden();
        $this->operator();
        $this->getJson($this->approvalsPath($subject->id, str_repeat('a', 192)))->assertUnprocessable();
        $this->getJson($this->approvalsPath(self::ABSENT, 'Export'))->assertNotFound();
    }
}
