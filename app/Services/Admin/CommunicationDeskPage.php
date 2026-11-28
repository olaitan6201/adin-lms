<?php

namespace App\Services\Admin;

use App\Enums\DeliveryStatus;
use App\Models\Announcement;
use App\Models\Forum;
use App\Models\NotificationDelivery;
use App\Models\StudyGroup;
use Carbon\CarbonImmutable;

final class CommunicationDeskPage
{
    /**
     * @return array{
     *     announcements: list<array<string, mixed>>,
     *     forums: list<array<string, mixed>>,
     *     groups: list<array<string, mixed>>,
     *     deliveries: array<string, mixed>
     * }
     */
    public function read(): array
    {
        return [
            'announcements' => $this->announcements(),
            'forums' => $this->forums(),
            'groups' => $this->groups(),
            'deliveries' => $this->deliveries(),
        ];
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
                'published' => $announcement->published_at === null
                    ? 'Draft'
                    : $announcement->published_at->timezone(config('app.timezone'))->format('d M Y H:i'),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function forums(): array
    {
        return Forum::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->withCount('posts')
            ->withMax('posts', 'posted_at')
            ->latest('id')
            ->limit(20)
            ->get()
            ->map(fn (Forum $forum): array => [
                'id' => $forum->id,
                'title' => $forum->title,
                'course' => $forum->offering?->curriculumCourse?->course?->code
                    ?? (string) $forum->offering?->external_offering_id,
                'posts' => (int) $forum->posts_count,
                'last_post' => $forum->posts_max_posted_at === null
                    ? 'No posts'
                    : CarbonImmutable::parse($forum->posts_max_posted_at)
                        ->timezone(config('app.timezone'))->format('d M Y H:i'),
            ])
            ->all();
    }

    /** @return list<array<string, mixed>> */
    private function groups(): array
    {
        return StudyGroup::query()
            ->with('offering.curriculumCourse.course:id,code')
            ->withCount('members')
            ->orderBy('name')
            ->limit(30)
            ->get()
            ->map(fn (StudyGroup $group): array => [
                'id' => $group->id,
                'name' => $group->name,
                'course' => $group->offering?->curriculumCourse?->course?->code
                    ?? (string) $group->offering?->external_offering_id,
                'members' => (int) $group->members_count,
            ])
            ->all();
    }

    /** @return array<string, mixed> */
    private function deliveries(): array
    {
        $counts = NotificationDelivery::query()
            ->selectRaw('status, count(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        return [
            'pending' => (int) $counts->get(DeliveryStatus::Pending->value, 0),
            'delivered' => (int) $counts->get(DeliveryStatus::Delivered->value, 0),
            'failed' => (int) $counts->get(DeliveryStatus::Failed->value, 0),
            'failures' => NotificationDelivery::query()
                ->with('notification:id,body')
                ->where('status', DeliveryStatus::Failed->value)
                ->latest('next_attempt_at')
                ->limit(10)
                ->get()
                ->map(fn (NotificationDelivery $delivery): array => [
                    'id' => $delivery->id,
                    'body' => $delivery->notification?->body ?? 'Notification removed',
                    'channel' => $delivery->channel->value,
                    'attempts' => $delivery->attempt_count,
                    'error' => $delivery->last_error_code ?? 'Not reported',
                ])
                ->all(),
        ];
    }
}
