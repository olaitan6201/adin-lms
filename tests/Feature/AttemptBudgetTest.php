<?php

namespace Tests\Feature;

use App\Models\User;
use Database\Seeders\DemoCampusSeeder;
use Illuminate\Cache\RateLimiter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Routing\Route;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

/**
 * The credential doors count the thing under attack, and every other door counts its own surface.
 *
 * A route throttle written as `throttle:60,1` has no key of its own: the framework builds it from the signed-in
 * account or the visitor's address, so the one hundred and forty-seven declarations written that way across eighteen
 * modules shared six counters, and a guest door could not tell one mailbox from another. These assertions hold the
 * properties the fix bought — a rejected credential wearies only the mailbox it tried, an address still cannot spray
 * across a list of them, one desk does not spend another's allowance, and a document budget follows the person who
 * asks for documents — none of which were observable from a route file, and none of which were tested before.
 */
final class AttemptBudgetTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed(DemoCampusSeeder::class);
    }

    public function test_rejected_passwords_weary_the_mailbox_they_tried_and_not_its_neighbour(): void
    {
        $victim = User::factory()->create(['email' => 'weary@example.test']);
        $bystander = User::factory()->create(['email' => 'bystander@example.test']);

        foreach (range(1, 6) as $try) {
            $this->post('/login', ['email' => $victim->email, 'password' => 'wrong-'.$try])->assertSessionHasErrors('email');
            $this->assertStringContainsString('credentials do not match', session('errors')->first('email'));
        }

        $this->post('/login', ['email' => $victim->email, 'password' => 'wrong-again'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));

        // The same address, a minute of failures, and nothing about the neighbour's allowance was spent.
        $this->post('/login', ['email' => $bystander->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->assertStringContainsString('credentials do not match', session('errors')->first('email'));
    }

    public function test_the_right_password_opens_a_door_an_earlier_slip_had_shut(): void
    {
        $user = User::factory()->create(['email' => 'slipped@example.test']);

        foreach (range(1, 5) as $try) {
            $this->post('/login', ['email' => $user->email, 'password' => 'wrong-'.$try])->assertSessionHasErrors('email');
        }

        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);

        // Signing out and back in after a mistyped password is the case the address ceiling would otherwise punish.
        $this->post('/logout');
        $this->post('/login', ['email' => $user->email, 'password' => 'wrong'])->assertSessionHasErrors('email');
        $this->post('/login', ['email' => $user->email, 'password' => 'password'])->assertRedirect();
        $this->assertAuthenticatedAs($user);
    }

    public function test_one_address_still_stops_a_spray_across_many_mailboxes(): void
    {
        // Thirty mailboxes, one address: no single target is weary, and the address ceiling is what remains.
        foreach (range(1, 30) as $try) {
            $this->post('/login', ['email' => 'nobody'.$try.'@example.test', 'password' => 'wrong']);
        }

        $this->post('/login', ['email' => 'fresh@example.test', 'password' => 'wrong'])
            ->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many sign-in attempts', session('errors')->first('email'));
    }

    public function test_a_weary_mailbox_does_not_bar_its_neighbours_from_a_recovery_link(): void
    {
        $victim = User::factory()->create(['email' => 'locked@example.test']);
        $neighbour = User::factory()->create(['email' => 'neighbour@example.test']);

        foreach (range(1, 6) as $request) {
            $this->post('/forgot-password', ['email' => $victim->email])->assertRedirect(route('password.request'));
        }

        $this->post('/forgot-password', ['email' => $victim->email])->assertSessionHasErrors('email');
        $this->assertStringContainsString('Too many recovery attempts', session('errors')->first('email'));

        $this->post('/forgot-password', ['email' => $neighbour->email])->assertRedirect(route('password.request'));
    }

    public function test_an_export_budget_closes_over_the_account_and_not_the_door(): void
    {
        // No report authority: each door answers for itself, and the budget only cares that twenty were opened.
        $this->actingAs(User::factory()->create());

        foreach (range(1, 20) as $build) {
            $this->assertNotSame(429, $this->get('/reports/export/xlsx')->getStatusCode(), "export $build");
        }

        $this->get('/reports/export/xlsx')->assertTooManyRequests()->assertHeader('Retry-After');
    }

    public function test_two_operator_desks_do_not_spend_each_other_allowance(): void
    {
        $this->academicUser('super_admin');

        foreach (range(1, 60) as $lookup) {
            $this->getJson('/admin/calendar/event-references?q=DEMO')->assertOk("lookup $lookup");
        }

        $this->getJson('/admin/calendar/event-references?q=DEMO')->assertTooManyRequests();

        // The shared counter this replaces would have refused the delivery desk on the same breath, and an officer
        // would have been told to wait by a door they had never opened.
        $this->getJson('/admin/delivery/intake/courses?q=Introduction')->assertOk();
    }

    public function test_a_surface_named_after_an_endpoint_counts_alone(): void
    {
        // Eighteen of the renamed buckets carry a dot, because they name an action rather than a screen. The
        // middleware takes the prefix as an opaque string, but that is an assumption worth holding in a test: were it
        // ever parsed, an endpoint budget would silently rejoin the module's, and a refused upload would be blamed on
        // the desk that happened to be open beside it.
        $middleware = new ThrottleRequests(app(RateLimiter::class));
        $request = Request::create('/admin/quality/run', 'POST');
        $request->setRouteResolver(fn () => new Route(['POST'], '/admin/quality/run', ['uses' => fn (): string => 'accepted']));
        $through = fn (): HttpResponse => new HttpResponse('accepted', 200);

        foreach (range(1, 6) as $run) {
            $this->assertSame(200, $middleware->handle($request, $through, 6, 1, 'admin.quality-run')->getStatusCode());
        }

        // Called outside the kernel the middleware refuses by exception rather than by response, which is the same
        // verdict the HTTP stack renders as a 429.
        $this->expectException(ThrottleRequestsException::class);
        $middleware->handle($request, $through, 6, 1, 'admin.quality-run');
    }

    public function test_an_endpoint_budget_does_not_open_the_module_budget_it_sits_in(): void
    {
        $middleware = new ThrottleRequests(app(RateLimiter::class));
        $request = Request::create('/admin/operations/import', 'POST');
        $request->setRouteResolver(fn () => new Route(['POST'], '/admin/operations/import', ['uses' => fn (): string => 'accepted']));
        $through = fn (): HttpResponse => new HttpResponse('accepted', 200);

        // Six runs spent the endpoint's allowance; the module it belongs to still has all sixty of its own.
        foreach (range(1, 6) as $run) {
            $middleware->handle($request, $through, 6, 1, 'operations.import');
        }

        $this->assertSame(200, $middleware->handle($request, $through, 60, 1, 'operations')->getStatusCode());
    }
}
