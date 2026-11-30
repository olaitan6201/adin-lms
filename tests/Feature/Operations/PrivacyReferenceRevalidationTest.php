<?php

namespace Tests\Feature\Operations;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\PrivacyDesk;
use Tests\TestCase;

/**
 * D-01 follow-through: every reference a desk submit carries is revalidated against the scope of the
 * lookup that offered it, and no page hands an officer a raw account or approval identifier to reuse.
 */
class PrivacyReferenceRevalidationTest extends TestCase
{
    use PrivacyDesk, RefreshDatabase;

    public function test_desk_hands_out_server_targets_instead_of_asking_for_identifiers(): void
    {
        $this->withoutExceptionHandling();
        $this->operator();
        $this->withoutVite()->get('/operations/privacy')->assertInertia(fn (Page $page) => $page
            ->has('cases.data')
            ->has('operations', 3)
            ->where('routes.cases', '/operations/privacy/cases')
            ->where('routes.caseAdvance', '/operations/privacy/cases/__CASE__')
            ->where('routes.approvals', '/operations/privacy/__SUBJECT__/approvals')
            ->where('routes.approvalOptions', '/operations/privacy/__SUBJECT__/approval-options')
            ->where('routes.execute', '/operations/privacy/__SUBJECT__/execute/__APPROVAL__')
            ->where('routes.incident', '/operations/privacy/incidents')
            ->where('routes.subjectOptions', '/operations/privacy/subject-options'));
    }

    public function test_the_case_register_names_the_officers_rather_than_their_identifiers(): void
    {
        $officer = $this->operator();
        $subject = User::factory()->create(['full_name' => 'Grace Adebayo']);
        $this->post('/operations/privacy/cases', [
            'kind' => 'subject_access', 'reference' => 'CASE-NAMED', 'subject_id' => $subject->id,
        ])->assertRedirect('/operations/privacy');

        $response = $this->withoutVite()->get('/operations/privacy')->assertOk();
        $response->assertInertia(fn (Page $page) => $page
            ->where('cases.data.0.reference', 'CASE-NAMED')
            ->where('cases.data.0.owner', $officer->full_name)
            ->where('cases.data.0.receipts.0.actor', $officer->full_name));
        $register = (string) json_encode($response->viewData('page')['props']['cases']);
        $this->assertStringNotContainsString($officer->id, $register);
        $this->assertStringNotContainsString($subject->id, $register);
    }

    public function test_an_account_the_lookup_would_not_offer_is_rejected_before_the_receipt_is_recorded(): void
    {
        $operator = $this->operator();
        $this->postJson($this->approvePath($operator->id), [
            'operation' => 'export', 'reference' => 'CASE-01', 'subject' => $operator->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.approved']);
    }

    public function test_a_reference_written_by_hand_is_rejected_before_the_receipt_is_recorded(): void
    {
        $subject = User::factory()->create();
        $this->operator();
        $this->postJson($this->approvePath($subject->id), [
            'operation' => 'export', 'reference' => 'CASE-01', 'subject' => 'the-quiet-account',
        ])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->postJson($this->approvePath($subject->id), [
            'operation' => 'export', 'reference' => 'CASE-01', 'subject' => self::ABSENT,
        ])->assertUnprocessable()->assertJsonValidationErrors('subject');
        $this->assertDatabaseCount('privacy_approval_receipts', 0);
    }

    public function test_an_account_that_does_not_exist_never_reaches_the_approval_action(): void
    {
        $this->operator();
        $this->postJson($this->approvePath(self::ABSENT), [
            'operation' => 'export', 'reference' => 'CASE-01', 'subject' => self::ABSENT,
        ])->assertNotFound();
        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.approved']);
    }

    public function test_a_reference_detached_from_the_target_of_the_request_is_rejected(): void
    {
        $subject = User::factory()->create();
        $this->operator();
        $receipt = $this->approval($subject->id, 'export', 'CASE-02');
        $this->operator();
        $this->postJson($this->executePath($subject->id, $receipt), [
            'reference' => 'CASE-02', 'approval' => self::ABSENT, 'subject' => User::factory()->create()->id,
        ])->assertUnprocessable()->assertJsonValidationErrors(['approval', 'subject']);
        $this->assertDatabaseMissing('audit_logs', ['action' => 'privacy.executed']);
        $this->assertDatabaseHas('privacy_approval_receipts', ['id' => $receipt, 'executed_by' => null]);
    }

    public function test_an_unchosen_subject_is_reported_as_a_lookup_miss_not_a_missing_field(): void
    {
        $this->operator();
        $this->post('/operations/privacy/cases', ['kind' => 'subject_access', 'reference' => 'ACCESS-10'])
            ->assertSessionHasErrors(['subject_id' => 'Choose the affected account from the search results.']);
        $this->assertDatabaseCount('privacy_case_files', 0);
    }

    public function test_opening_a_case_rejects_an_account_that_the_lookup_would_not_offer(): void
    {
        $operator = $this->operator();
        $base = ['kind' => 'subject_access', 'reference' => 'ACCESS-9'];
        $this->postJson('/operations/privacy/cases', $base + ['subject_id' => self::ABSENT])
            ->assertUnprocessable()->assertJsonValidationErrors('subject_id');
        $this->postJson('/operations/privacy/cases', $base + ['subject_id' => $operator->id])
            ->assertUnprocessable()->assertJsonValidationErrors('subject_id');
        $this->assertDatabaseCount('privacy_case_files', 0);
    }
}
