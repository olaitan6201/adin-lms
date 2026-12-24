<?php

namespace App\Policies;

use App\Models\Forum;
use App\Models\User;
use App\Services\Community\CommunityAudience;

class ForumPolicy
{
    public function __construct(private CommunityAudience $audience) {}

    /**
     * One existence test against the same rule the forum lists apply, so a board cannot show a door the
     * route behind it refuses, and a single check no longer costs a query per audience branch.
     */
    public function view(User $user, Forum $forum): bool
    {
        return $this->audience->visibleForums(Forum::whereKey($forum->id), $user->id)->exists();
    }

    public function moderate(User $user, Forum $forum): bool
    {
        return $this->audience->teachers($forum->offering_id)->whereKey($user->id)->exists();
    }
}
