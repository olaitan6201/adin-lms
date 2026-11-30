<?php

namespace Tests\Feature;

use App\Enums\QualityAuditAction;
use App\Http\Requests\Admin\DecideQualityFindingRequest;
use App\Models\AuditLog;
use App\Models\QualityFinding;
use App\Models\User;
use App\Services\Quality\RecordFindingDecision;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Tests\Support\BuildsQualityDesk;
use Tests\TestCase;

/**
 * A reviewer's decision on one compliance finding, proved at the boundaries the live tree
 * exposes: the persisted state move, the audit row with its reason, the policy that keeps a
 * closure with the reviewer who raised the finding, and the form request's authorization and
 * validation bags. The HTTP legs run against the registered quality.finding.decide endpoint in
 * QualityDeskTest, so the synthetic route below only carries the {finding} binding a request
 * needs before it reaches the router.
 */
final class QualityFindingDecisionTest extends TestCase
{
    use BuildsQualityDesk;
    use RefreshDatabase;

    public function test_decision_moves_the_finding_and_records_its_audit_row(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'instructor_allocation')->sole();
        $this->assertSame('open', $finding->state->value);

        app(RecordFindingDecision::class)->execute($actor, $finding, 'Instructor allocated and register confirmed.');
        $moved = $finding->fresh();

        $this->assertSame('acknowledged', $moved->state->value);
        $this->assertNull($moved->resolved_at);
        $this->assertNull($moved->resolved_by);

        $log = AuditLog::query()->where('subject_key', 'quality_findings:'.$finding->id)
            ->where('action', QualityAuditAction::FindingDecided->value)->sole();
        $this->assertSame($actor->id, $log->actor_id);
        $this->assertSame('Instructor allocated and register confirmed.', $log->details['reason']);
        $this->assertSame('open', $log->details['from']);
        $this->assertSame('acknowledged', $log->details['to']);
        $this->assertSame('instructor_allocation', $log->details['check']);
        $this->assertSame(1, AuditLog::where('action', QualityAuditAction::FindingDecided->value)->count());
    }

    public function test_second_decision_on_a_closed_finding_is_refused_without_overwriting(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'course_outline')->sole();
        $decisions = app(RecordFindingDecision::class);
        $decisions->execute($actor, $finding, 'Acknowledged with the owning lecturer.');
        $decisions->execute($actor, $finding->fresh(), 'Outline filed; closing the finding.');

        $closed = $finding->fresh();
        $this->assertSame('resolved', $closed->state->value);
        $this->assertNotNull($closed->resolved_at);
        $this->assertSame($actor->id, $closed->resolved_by);
        $this->assertFalse($actor->can('advance', $closed));

        try {
            app(RecordFindingDecision::class)->execute($actor, $closed, 'A second closure attempt.');
            $this->fail('A closed compliance finding must not move again.');
        } catch (RuntimeException $rejected) {
            $this->assertSame('This compliance finding is already closed.', $rejected->getMessage());
        }

        $this->assertSame('resolved', $closed->fresh()->state->value);
        $this->assertSame(2, AuditLog::query()->where('subject_key', 'quality_findings:'.$finding->id)
            ->where('action', QualityAuditAction::FindingDecided->value)->count());
    }

    public function test_closure_belongs_to_the_reviewer_who_raised_the_finding(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'course_outline')->sole();

        $this->assertSame($actor->id, $finding->raised_by);
        $this->assertTrue($actor->can('advance', $finding));
        $this->assertTrue($this->anotherQualityOfficer()->can('advance', $finding));
        $this->assertFalse($this->complianceOutsider()->can('advance', $finding));

        $acknowledged = app(RecordFindingDecision::class)->execute($actor, $finding, 'Acknowledge the recorded gap.');
        $this->assertFalse($this->anotherQualityOfficer()->can('advance', $acknowledged));
        $this->assertFalse($this->complianceOutsider()->can('advance', $acknowledged));
        $this->assertTrue($actor->can('advance', $acknowledged));
    }

    public function test_request_refuses_a_role_without_the_compliance_grant_with_an_authorization_error(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'instructor_allocation')->sole();
        $this->assertTrue($this->decisionRequest($actor, $finding, ['reason' => 'Allocated and confirmed.'])->authorize());

        $outsider = $this->decisionRequest($this->complianceOutsider(), $finding, ['reason' => 'Allocated and confirmed.']);
        $this->expectException(AuthorizationException::class);
        $outsider->validateResolved();
    }

    public function test_request_names_the_reason_violations_in_the_validation_error_bag(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'instructor_allocation')->sole();

        $this->assertSame(['reason' => ['The reason field is required.']], $this->bagFor($actor, $finding, []));
        $this->assertSame(['reason' => ['The reason field must be at least 5 characters.']], $this->bagFor($actor, $finding, ['reason' => 'no']));
        $this->assertSame(
            ['reason' => ['The reason field must not be greater than 500 characters.']],
            $this->bagFor($actor, $finding, ['reason' => str_repeat('x', 501)]),
        );
        $this->assertSame([], $this->bagFor($actor, $finding, ['reason' => 'Instructor allocated and register confirmed.']));
    }

    public function test_decision_request_still_resolves_an_entitled_reason_without_touching_the_store(): void
    {
        $actor = $this->signInQualityOfficer();
        $this->seedComplianceCatalogue();
        $this->post('/admin/qa/run')->assertRedirect();
        $finding = QualityFinding::where('check_code', 'instructor_allocation')->sole();
        $decided = $this->decisionRequest($actor, $finding, ['reason' => 'Allocated and confirmed.']);

        $decided->validateResolved();
        $this->assertSame('Allocated and confirmed.', $decided->reason());
        $this->assertSame('open', $finding->fresh()->state->value);
        $this->assertSame(0, AuditLog::where('action', QualityAuditAction::FindingDecided->value)->count());
    }

    /** @param array<string, string> $data */
    private function bagFor(User $actor, QualityFinding $finding, array $data): array
    {
        try {
            $this->decisionRequest($actor, $finding, $data)->validateResolved();
        } catch (ValidationException $rejected) {
            return $rejected->errors();
        }

        return [];
    }

    /** @param array<string, string> $data */
    private function decisionRequest(User $actor, QualityFinding $finding, array $data): DecideQualityFindingRequest
    {
        $path = '/admin/qa/findings/'.$finding->id.'/decision';
        $request = DecideQualityFindingRequest::create($path, 'POST', $data);
        $request->setContainer($this->app);
        $request->setRedirector($this->app->make('redirect'));
        $request->setUserResolver(fn () => $actor);
        $route = app('router')->newRoute(['POST'], '/admin/qa/findings/{finding}/decision', ['as' => 'quality.finding.decide']);
        $route->bind(Request::create($path, 'POST'));
        $route->setParameter('finding', $finding);
        $request->setRouteResolver(fn () => $route);

        return $request;
    }
}
