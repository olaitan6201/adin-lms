<?php

namespace Tests\Feature;

use App\Models\User;
use App\Notifications\AccountResetLink;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Inertia\Testing\AssertableInertia as Page;
use Tests\TestCase;

/**
 * The door a reset link opens: only to the person who is signed out, carrying the token they arrived with and
 * the address the link named. A token is never read as an account here, so the door cannot hand a stranger the
 * email address belonging to a link they found.
 */
final class PasswordResetScreenTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_link_opens_the_form_with_its_own_token_and_the_address_it_named(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'Amina@example.test']);
        $this->post('/forgot-password', ['email' => 'amina@example.test'])->assertRedirect();
        $token = Notification::sent($user, AccountResetLink::class)->sole()->token;

        $this->get("/reset-password/$token?email=amina@example.test")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Auth/ResetPassword')
                ->where('token', $token)
                ->where('email', 'amina@example.test'));
    }

    public function test_a_token_is_never_read_back_as_the_account_it_belongs_to(): void
    {
        Notification::fake();
        $user = User::factory()->create();
        $this->post('/forgot-password', ['email' => $user->email])->assertRedirect();
        $token = Notification::sent($user, AccountResetLink::class)->sole()->token;

        $screen = $this->get("/reset-password/$token")
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Auth/ResetPassword')
                ->where('token', $token)
                ->where('email', ''))
            ->inertiaProps();

        $this->assertStringNotContainsString($user->email, json_encode($screen, JSON_THROW_ON_ERROR));
    }

    public function test_an_account_already_signed_in_is_not_handed_the_reset_form(): void
    {
        $this->actingAs(User::factory()->create());

        $this->get('/reset-password/'.str_repeat('a', 64))->assertRedirect();
    }

    public function test_a_guest_reaching_the_door_is_not_asked_to_sign_in_first(): void
    {
        $this->get('/reset-password/'.str_repeat('b', 64))
            ->assertOk()
            ->assertInertia(fn (Page $page) => $page->component('Auth/ResetPassword'));
    }
}
