<?php

namespace App\Services\Admin;

use App\Enums\PermissionCode;
use App\Models\Announcement;
use App\Models\Forum;
use App\Models\Post;
use App\Models\StudyGroup;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use App\Services\Community\CommunityAudience;
use Carbon\CarbonImmutable;

final class CommunicationDeskPage
{
    /**
     * Table headers ship with the rows they describe so the desk cannot drift
     * from the read model. The empty trailing label is the prototype's row
     * action column, whose width the Table component owns.
     *
     * @var array<string, list<string>>
     */
    public const COLUMNS = [
        'forums' => ['Forum', 'Threads', 'Posts', 'Last activity', ''],
        'threads' => ['Thread', 'Author', 'Replies', 'Updated', ''],
        'groups' => ['Group', 'Members', 'Forums', 'Posts', 'Last activity'],
        'announcements' => ['Notice', 'Audience', 'Date', 'Status'],
    ];

    public function __construct(
        private CommunicationThreads $threads,
        private ScopedAuthority $authority,
        private CommunityAudience $audience,
    ) {}

    /**
     * @return array{
     *     forums: list<array<string, mixed>>,
     *     groups: list<array<string, mixed>>,
     *     messages: list<array<string, mixed>>,
     *     threads: array{list: list<array<string, mixed>>, hidden: int},
     *     announcements: list<array<string, mixed>>,
     *     columns: array<string, list<string>>,
     *     links: array<string, string|null>
     * }
     */
    public function read(User $actor): array
    {
        return [
            'forums' => $this->forums($actor),
            'groups' => $this->groups(),
            'messages' => $this->threads->conversations($actor),
            'threads' => $this->threads->recent(),
            'announcements' => $this->announcements(),
            'columns' => self::COLUMNS,
            'links' => $this->links($actor),
        ];
    }

    /** @return list<array<string, mixed>> */
    private function forums(User $actor): array
    {
        $rows = Forum::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->withCount('posts')
            ->withMax('posts', 'posted_at')
            ->addSelect(['threads' => Post::query()->selectRaw('count(*)')
                ->whereColumn('posts.forum_id', 'forums.id')->whereNull('posts.parent_id')])
            ->latest('id')
            ->limit(20)
            ->get();
        $opened = $this->opened($actor, $rows->modelKeys());

        return $rows
            ->map(function (Forum $forum) use ($opened): array {
                $moderates = in_array($forum->id, $opened, true);

                return [
                    'id' => $forum->id,
                    'title' => $forum->title,
                    'course' => $forum->offering?->curriculumCourse?->course?->code
                        ?? (string) $forum->offering?->external_offering_id,
                    'threads' => (int) $forum->threads,
                    'posts' => (int) $forum->posts_count,
                    'last_post' => $this->moment($forum->posts_max_posted_at),
                    'moderate' => $moderates ? route('community.discussion', $forum->id, absolute: false) : null,
                ];
            })
            ->all();
    }

    /**
     * Which of the forums this page lists the actor may open, asked of the database once for the twenty
     * rows instead of through the policy for each row.
     *
     * @param  list<string>  $ids
     * @return list<string>
     */
    private function opened(User $actor, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return $this->audience->visibleForums(Forum::query()->whereIn('id', $ids), $actor->id)
            ->pluck('id')
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function groups(): array
    {
        return StudyGroup::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->withCount('members')
            ->addSelect(['forums' => Forum::query()->selectRaw('count(*)')
                ->whereColumn('forums.group_id', 'study_groups.id')])
            ->addSelect(['posts' => Post::query()
                ->selectRaw('count(*)')
                ->join('forums as group_forums', 'group_forums.id', '=', 'posts.forum_id')
                ->whereColumn('group_forums.group_id', 'study_groups.id')])
            ->addSelect(['last_post' => Post::query()
                ->selectRaw('max(posts.posted_at)')
                ->join('forums as group_forums', 'group_forums.id', '=', 'posts.forum_id')
                ->whereColumn('group_forums.group_id', 'study_groups.id')])
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn (StudyGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'course' => $group->offering?->curriculumCourse?->course?->code
                    ?? (string) $group->offering?->external_offering_id,
                'members' => (int) $group->members_count,
                'forums' => (int) $group->forums,
                'posts' => (int) $group->posts,
                'last_post' => $this->moment($group->last_post, 'No activity'),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function announcements(): array
    {
        return Announcement::query()
            ->with(['author:id,full_name', 'offering.curriculumCourse.course:id,code'])
            ->latest('published_at')
            ->limit(20)
            ->get()
            ->map(fn (Announcement $announcement): array => [
                'id' => $announcement->id,
                'body' => $announcement->body,
                'scope' => $announcement->offering?->curriculumCourse?->course?->code
                    ?? ($announcement->offering === null ? 'Institution' : (string) $announcement->offering->external_offering_id),
                'author' => $announcement->author?->full_name ?? 'Unknown author',
                'published' => $this->moment($announcement->published_at, 'Not published'),
                'status' => $announcement->published_at === null ? 'Draft' : 'Sent',
            ])
            ->all();
    }

    /** @return array<string, string|null> */
    private function links(User $actor): array
    {
        return [
            // The prototype header action is notification preferences; the desk
            // settings page is still being moved by another owner, so link the
            // stable personal surface that already offers the desk hand-off.
            'notificationSettings' => route('community.notifications.settings', absolute: false),
            'inbox' => route('community.inbox', absolute: false),
            // DeliveryRecoveryController owns failed deliveries and retrying them.
            // The desk links there instead of copying that read model, and only for
            // an operator who can actually pass that controller's own gate.
            'deliveryFailures' => $this->authority->institutionAllows($actor, PermissionCode::OperationsManage)
                ? route('community.delivery.failures', absolute: false)
                : null,
        ];
    }

    private function moment(mixed $moment, string $fallback = 'No activity'): string
    {
        if ($moment === null) {
            return $fallback;
        }

        return CarbonImmutable::parse($moment)
            ->timezone(config('app.timezone'))
            ->format('d M Y H:i');
    }
}
