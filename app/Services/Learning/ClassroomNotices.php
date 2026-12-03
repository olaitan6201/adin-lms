<?php

namespace App\Services\Learning;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Models\ClassSession;
use App\Services\Community\CommunityAudience;
use App\Services\Community\NoticeOutbox;
use Illuminate\Validation\ValidationException;

final class ClassroomNotices
{
    public function __construct(private CommunityAudience $audience, private NoticeOutbox $outbox) {}

    public function validateAudience(ClassAnnouncementAudience $audience): void
    {
        if ($audience === ClassAnnouncementAudience::Guardians) {
            throw ValidationException::withMessages([
                'announcement' => 'Guardian classroom announcement consent is not configured. Choose students only or no announcement.',
            ]);
        }
    }

    public function record(ClassSession $session, ClassAnnouncementAudience $audience): void
    {
        $this->validateAudience($audience);
        if ($audience === ClassAnnouncementAudience::None) {
            return;
        }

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
        $url = route('learning.classes', ['offering' => $session->offering_id], absolute: false);

        $this->outbox->record(
            $this->audience->learners($session->offering_id),
            'classroom:'.$session->id.':'.$fingerprint,
            $session->title.': class schedule updated ('.$session->status->value.'). View the authenticated class page: '.$url,
        );
    }
}
