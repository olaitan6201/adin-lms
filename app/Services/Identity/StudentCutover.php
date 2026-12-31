<?php

namespace App\Services\Identity;

use App\Models\User;
use App\Services\Integrations\PortalStudent;
use Illuminate\Support\Str;

final class StudentCutover
{
    /** @var list<string>|null */
    private ?array $userIds = null;

    public function __construct(private readonly PortalStudent $students) {}

    public function ensureConfigured(): void
    {
        if ($this->userIds !== null) {
            return;
        }

        $ids = config('student-sso.cutover_user_ids');
        abort_unless(is_array($ids) && array_is_list($ids), 503);
        foreach ($ids as $id) {
            abort_unless(is_string($id) && Str::isUuid($id) && strtolower($id) === $id, 503);
        }

        $this->userIds = $ids;
    }

    public function requiresPortal(User $user): bool
    {
        $this->ensureConfigured();

        return in_array($user->getKey(), $this->userIds, true) && $this->students->isStudentOnly($user);
    }
}
