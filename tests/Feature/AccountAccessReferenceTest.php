<?php

namespace Tests\Feature;

use App\Enums\ReferenceKind;
use App\Models\Faculty;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\Support\AcademicAccess;
use Tests\TestCase;

final class AccountAccessReferenceTest extends TestCase
{
    use AcademicAccess, RefreshDatabase;

    public function test_reference_hrefs_match_the_named_lookup_routes_and_serve(): void
    {
        $this->academicUser('super_admin');
        Faculty::factory()->create(['code' => 'SCI', 'name' => 'Science']);
        $target = User::factory()->create();

        $response = $this->get("/accounts/$target->id/access")->assertOk();
        $response->assertInertia(fn (AssertableInertia $page) => $page
            ->component('Admin/Accounts/Access')
            ->where('editable', true)
            ->where('reference_hrefs', collect(ReferenceKind::cases())->mapWithKeys(
                fn (ReferenceKind $kind): array => [
                    $kind->value => route('accounts.access.references', [
                        'account' => $target->id,
                        'kind' => $kind->value,
                    ], absolute: false),
                ],
            )->all()));

        foreach (ReferenceKind::cases() as $kind) {
            $this->get(route('accounts.access.references', [
                'account' => $target->id,
                'kind' => $kind->value,
                'q' => 'Sc',
            ], absolute: false))->assertOk();
        }
    }

    public function test_read_only_viewer_receives_no_reference_hrefs(): void
    {
        $actor = $this->academicUser('super_admin');

        $this->get("/accounts/$actor->id/access")
            ->assertInertia(fn (AssertableInertia $page) => $page
                ->where('editable', false)
                ->where('reference_hrefs', null));
    }
}
