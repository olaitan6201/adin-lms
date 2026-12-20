<?php

namespace Tests\Feature\Operations;

use App\Enums\RoleCode;
use App\Models\User;
use Database\Seeders\AuthoritySeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Inertia\Testing\AssertableInertia as Page;
use Tests\Support\OperationsAccess;
use Tests\TestCase;

/**
 * The exchange desk itself, read by the officer it belongs to: the surface a rail entry lands on, the token its
 * own restore form posts with, the package ceiling the browser is never asked to cross, and the authority door
 * that keeps it from every account the institution has not given portability to.
 */
final class CourseExchangeDeskTest extends TestCase
{
    use OperationsAccess, RefreshDatabase;

    public function test_the_desk_names_itself_and_carries_the_token_of_the_session_that_rendered_it(): void
    {
        $this->operator();
        $token = $this->withoutVite()->get('/operations/courses')->assertOk()->inertiaProps('csrf');

        $this->assertSame(csrf_token(), $token, 'The restore form posts with a token the session will refuse.');

        $this->withoutVite()->get('/operations/courses')
            ->assertInertia(fn (Page $page) => $page->component('Operations/CourseExchange'));
    }

    public function test_the_package_ceiling_never_rises_above_what_the_server_would_refuse(): void
    {
        $this->operator();
        $limit = $this->withoutVite()->get('/operations/courses')->assertOk()->inertiaProps('uploadLimit');

        $this->assertSame(min(9437184, UploadedFile::getMaxFilesize()), $limit);
        $this->assertLessThanOrEqual(UploadedFile::getMaxFilesize(), $limit);
    }

    public function test_the_desk_stays_shut_on_an_account_without_portability_authority(): void
    {
        $this->seed(AuthoritySeeder::class);
        $this->actingAs(User::factory()->create())->get('/operations/courses')->assertForbidden();

        $this->operator(RoleCode::IctAdmin);
        $this->get('/operations/courses')->assertForbidden();
    }

    public function test_a_guest_is_sent_to_sign_in_before_the_desk_renders(): void
    {
        $this->get('/operations/courses')->assertRedirect('/login');
    }
}
