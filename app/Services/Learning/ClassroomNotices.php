<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\NotificationCategory;
use App\Enums\NotificationChannel;
use App\Models\ClassSession;
use App\Models\NotificationPreference;
use App\Models\User;
use App\Services\Community\CommunityAudience;
use App\Services\Community\NoticeOutbox;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Validation\ValidationException;

final class ClassroomNotices
{
    public function __construct(private CommunityAudience $audience, private NoticeOutbox $outbox) {}

    /**
     * Guardians receive a classroom notice only after they opt in to the
     * Announcements family on their own notification desk; otherwise the schedule
     * update is rejected before the session is written.
     */
    public function validateAudience(string $offering, ClassAnnouncementAudience $audience): void
    {
        if ($audience === ClassAnnouncementAudience::Guardians && ! $this->consentedGuardians($offering)->exists()) {
            throw ValidationException::withMessages([
                'announcement' => 'No guardian has enabled classroom announcements. Choose students only or no announcement.',
            ]);
        }
    }

    public function record(ClassSession $session, ClassAnnouncementAudience $audience): void
    {
        $this->validateAudience($session->offering_id, $audience);
        if ($audience === ClassAnnouncementAudience::None) {
            return;
        }

        $guardians = $audience === ClassAnnouncementAudience::Guardians;
        $fingerprint = hash('sha256', json_encode([
            $session->offering_id,
            $session->title,
            $session->starts_at->utc()->toIso8601String(),
            $session->ends_at->utc()->toIso8601String(),
            $session->status->value,
            $session->meeting_url,
            $session->recording_material_id,
            $audience->value,
        ], JSON_THROW_ON_ERROR));
        $url = $guardians
            ? route('guardian.index', absolute: false)
            : route('learning.classes', ['offering' => $session->offering_id], absolute: false);
        $destination = $guardians ? 'Open the guardian workspace' : 'View the authenticated class page';

        $this->outbox->record(
            $guardians
                ? $this->consentedGuardians($session->offering_id)
                : $this->audience->learners($session->offering_id),
            'classroom:'.$session->id.':'.$fingerprint,
            $session->title.': class schedule updated ('.$session->status->value.'). '.$destination.': '.$url,
        );
    }

    /** @return Builder<User> */
    private function consentedGuardians(string $offering): Builder
    {
        $preferences = NotificationPreference::query()
            ->where('category', NotificationCategory::Announcements->value)
            ->whereHas('channels', fn (Builder $channels): Builder => $channels
                ->where('channel', NotificationChannel::Email->value)
                ->where('enabled', true))
            ->select('user_id');

        return $this->audience->guardians($offering)->whereIn('id', $preferences);
    }
}
