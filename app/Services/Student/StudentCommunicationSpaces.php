<?php

namespace App\Services\Student;

use App\Enums\PostModerationState;
use App\Models\Forum;
use App\Models\User;
use App\Services\Community\CommunityAudience;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * The two space panes a learner reads: the course forums open to them and the study groups they belong to.
 * A group's own space is the forum bound to it, so both panes count the same visible posts, and a post a
 * moderator hides counts in neither.
 */
final class StudentCommunicationSpaces
{
    public function __construct(private readonly CommunityAudience $audience) {}

    /**
     * @param  array{ids: list<string>, codes: array<string, string>, enrolmentIds: list<string>}  $scope
     * @return array{forums: list<array<string, mixed>>, groups: list<array<string, mixed>>}
     */
    public function build(User $user, array $scope): array
    {
        if ($scope['ids'] === []) {
            return ['forums' => [], 'groups' => []];
        }

        $forums = $this->audience->visibleForums(
            Forum::whereIn('offering_id', $scope['ids'])->orderBy('title')->orderBy('id'),
            $user->id,
        )->get(['id', 'title', 'group_id', 'offering_id']);
        $counts = $this->counts($forums->pluck('id')->all());

        return [
            'forums' => $forums->whereNull('group_id')
                ->map(fn (Forum $forum): array => $this->forumRow($forum, $scope, $counts))
                ->values()
                ->all(),
            'groups' => $this->groups($scope, $forums, $counts),
        ];
    }

    /**
     * Threads, posts and the newest visible post for each forum, read in one pass.
     *
     * @param  list<string>  $ids
     * @return array<string, object>
     */
    private function counts(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return DB::table('posts')
            ->whereIn('forum_id', $ids)
            ->where('moderation_state', PostModerationState::Visible->value)
            ->groupBy('forum_id')
            ->get([
                'forum_id',
                DB::raw('count(*) as posted'),
                DB::raw('sum(case when parent_id is null then 1 else 0 end) as rooted'),
                DB::raw('max(posted_at) as last_posted_at'),
            ])
            ->keyBy('forum_id')
            ->all();
    }

    /** @param  array<string, object>  $counts */
    private function forumRow(Forum $forum, array $scope, array $counts): array
    {
        $measure = $counts[$forum->id] ?? null;

        return [
            'id' => $forum->id,
            'name' => $forum->title,
            'code' => $scope['codes'][$forum->offering_id] ?? 'Course',
            'count' => (int) ($measure->rooted ?? 0),
            'posts' => (int) ($measure->posted ?? 0),
            'last' => $this->stamp($measure->last_posted_at ?? null),
            'href' => $this->discussion($forum->id),
        ];
    }

    /**
     * The groups this learner is entered on, each with its own space. A group without a forum has no
     * destination yet, so it keeps no door rather than pointing at a page that would refuse the visit.
     *
     * @param  Collection<int, Forum>  $forums
     * @param  array<string, object>  $counts
     * @return list<array<string, mixed>>
     */
    private function groups(array $scope, $forums, array $counts): array
    {
        if ($scope['enrolmentIds'] === []) {
            return [];
        }

        $teams = DB::table('study_groups as g')
            ->join('group_members as mate', 'mate.group_id', '=', 'g.id')
            ->whereIn('g.offering_id', $scope['ids'])
            ->whereIn('g.id', function ($query) use ($scope): void {
                $query->select('own.group_id')
                    ->from('group_members as own')
                    ->whereIn('own.enrolment_id', $scope['enrolmentIds']);
            })
            ->groupBy('g.id', 'g.name', 'g.offering_id')
            ->orderBy('g.name')
            ->orderBy('g.id')
            ->get(['g.id', 'g.name', 'g.offering_id', DB::raw('count(*) as enrolled')]);

        return $teams->map(function (object $team) use ($scope, $forums, $counts): array {
            $spaces = $forums->where('group_id', $team->id);
            $posted = $spaces->sum(fn (Forum $forum): int => (int) ($counts[$forum->id]->posted ?? 0));
            $newest = $spaces->map(fn (Forum $forum): ?string => isset($counts[$forum->id])
                ? (string) $counts[$forum->id]->last_posted_at : null)
                ->filter()
                ->max();
            $first = $spaces->first();

            return [
                'id' => $team->id,
                'name' => $team->name,
                'code' => $scope['codes'][$team->offering_id] ?? 'Course',
                'count' => (int) $team->enrolled,
                'posts' => $posted,
                'last' => $this->stamp($newest),
                'href' => $first === null ? null : $this->discussion($first->id),
            ];
        })->values()->all();
    }

    /** The discussion page, or nothing when the learner has no route that serves it. */
    private function discussion(string $forumId): ?string
    {
        return Route::has('community.discussion')
            ? route('community.discussion', $forumId, false)
            : null;
    }

    /** The newest post in the learner's own app-timezone words, or the app's absence word. */
    private function stamp(mixed $postedAt): string
    {
        if ($postedAt === null || $postedAt === '') {
            return 'No posts yet';
        }

        return Carbon::parse((string) $postedAt)
            ->timezone(config('app.timezone'))
            ->format('j M, H:i');
    }
}
