<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Admin\GradeBoundaryScaleDeskTest;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The doors that name a record in their path refuse a name that could never belong to one.
 *
 * A UUID-keyed model refuses a malformed slug before it issues anything, so this was never the leak the typed
 * columns expose elsewhere: a request that queries an identifier outside binding answers a server database with
 * a failed statement rather than a missing row, which is what {@see GradeBoundaryScaleDeskTest}
 * and the copy-bank and examination-desk suites keep pinned. The route constraint is the cheaper answer: the
 * router refuses the address itself, so a mistyped link never opens a session, spends a throttle slot, crosses a
 * policy or reaches a door that was written for a record. These cases hold that refusal for the doors whose
 * shape is declared at declaration rather than inherited from a group.
 */
final class MalformedReferenceTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    /** @return array<string, array{string, string}> */
    public static function doors(): array
    {
        return [
            'the learning desk' => ['get', '/courses/not-a-reference/learning'],
            'a downloaded material' => ['get', '/courses/not-a-reference/learning/files/not-a-version'],
            'one class session' => ['get', '/courses/not-a-reference/learning/classes/not-a-session/register'],
            'the integrations shelf' => ['get', '/courses/not-a-reference/integrations'],
            'an assignment' => ['get', '/assignments/not-a-reference'],
            'a score at the item desk' => ['post', '/assessment-items/not-a-reference/score'],
            'the start of a paper' => ['post', '/examinations/not-a-reference/start'],
            'an open attempt' => ['get', '/attempts/not-a-reference'],
        ];
    }

    #[DataProvider('doors')]
    public function test_a_door_refuses_a_reference_that_cannot_be_an_identifier(string $verb, string $path): void
    {
        $this->academicUser('institutional_admin');

        $this->{$verb}($path)->assertNotFound();
    }

    public function test_a_reference_of_the_right_shape_still_reaches_the_desk(): void
    {
        $this->academicUser('institutional_admin');

        $this->get('/courses/'.Str::uuid().'/learning')->assertNotFound();
        $this->get('/assignments/'.Str::uuid())->assertNotFound();
    }
}
