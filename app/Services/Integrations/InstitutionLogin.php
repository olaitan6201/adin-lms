<?php

namespace App\Services\Integrations;

use App\Models\User;
use App\Services\Identity\StudentCutover;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

final class InstitutionLogin
{
    public function __construct(private OidcExchange $exchange, private StudentCutover $cutover) {}

    private function registration(): array
    {
        $registration = config('integrations.oidc');
        abort_unless(is_array($registration) && $registration, 404);
        foreach (['issuer', 'authorization', 'token', 'callback'] as $field) {
            $url = $registration[$field] ?? null;
            abort_unless(LibraryProfiles::publicLink($url) && ! str_contains($url, '?') && ! str_contains($url, '#'), 503);
        }

        abort_unless(is_string($registration['client'] ?? null) && $registration['client'] !== ''
            && is_array($registration['jwks']['keys'] ?? null) && config('integrations.oidc_secret'), 503);

        return $registration;
    }

    public function begin(Request $request): string
    {
        return $this->exchange->begin($request, $this->registration());
    }

    public function resolve(Request $request): User
    {
        $registration = $this->registration();
        $identity = $this->exchange->verify($request, $registration, portal: false);
        $matches = collect($registration['mappings'] ?? [])->filter(fn ($row) => ($row['issuer'] ?? null) === $identity->issuer
            && ($row['subject'] ?? null) === $identity->subject);
        abort_unless($matches->count() === 1 && Str::isUuid($matches->first()['user_id'] ?? ''), 403);
        $user = User::whereKey($matches->first()['user_id'])->where('status', 'active')->first();
        abort_unless($user && ! $this->cutover->requiresPortal($user), 403);

        return $user;
    }
}
