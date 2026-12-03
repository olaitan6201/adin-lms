<?php

namespace App\Enums\Learning;

enum ClassroomAuditAction: string
{
    case Scheduled = 'class.scheduled';
    case Updated = 'class.updated';
    case Cancelled = 'class.cancelled';
    case AudienceSelected = 'class.audience_selected';
    case RecordingAttached = 'class.recording_attached';
}
