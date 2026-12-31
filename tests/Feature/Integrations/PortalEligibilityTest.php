<?php

namespace Tests\Feature\Integrations;

use App\Models\Enrolment;
use App\Models\Student;
use App\Policies\LearningPolicy;
use App\Services\Integrations\PortalEligibility;
use App\Services\Integrations\VerifiedLogin;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Tests\TestCase;

final class PortalEligibilityTest extends TestCase
{
    use RefreshDatabase;
    use SimulatesPortalLogin;

    public function test_live_identity_is_not_a_course_entitlement_and_never_restores_withdrawn_records(): void
    {
        $student = Student::factory()->create();
        $this->configurePortal($student);
        $enrolment = Enrolment::factory()->withdrawn()->create(['student_id' => $student->id]);
        Http::fake([self::ISSUER.'/oauth/userinfo' => Http::sequence()
            ->push(['sub' => self::SUBJECT])->pushStatus(403)]);
        $identity = new VerifiedLogin(self::ISSUER, self::SUBJECT, time() + 900, 'synthetic-bearer');

        $user = app(PortalEligibility::class)->account($identity);
        $this->assertSame($student->user_id, $user->id);
        $this->assertNull(app(LearningPolicy::class)->enrolment($user->id, $enrolment->offering));
        $this->assertDenied($identity, 403);
        Http::assertSentCount(2);
        $this->assertDatabaseHas('enrolments', ['id' => $enrolment->id, 'status' => 'withdrawn']);
    }

    public static function rejectedResponses(): array
    {
        return [
            [401, [], 403], [403, [], 403], [200, ['sub' => 'different'], 403],
            [503, [], 503], [200, [], 503], [302, [], 503], [429, [], 503],
        ];
    }

    #[DataProvider('rejectedResponses')]
    public function test_denials_and_unavailable_responses_are_distinct(int $status, array $body, int $expected): void
    {
        $this->configurePortal(Student::factory()->create());
        Http::fake([self::ISSUER.'/oauth/userinfo' => Http::response($body, $status)]);

        $this->assertDenied(new VerifiedLogin(self::ISSUER, self::SUBJECT, time() + 900, 'synthetic-bearer'), $expected);
        Http::assertSentCount(1);
    }

    private function assertDenied(VerifiedLogin $identity, int $expected): void
    {
        try {
            app(PortalEligibility::class)->account($identity);
            $this->fail('Expected the live check to block access.');
        } catch (HttpExceptionInterface $e) {
            $this->assertSame($expected, $e->getStatusCode());
        }
    }
}
