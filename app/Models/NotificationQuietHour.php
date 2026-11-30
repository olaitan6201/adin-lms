<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationQuietHour extends DomainModel
{
    protected $table = 'notification_quiet_hours';

    protected $fillable = [
        'user_id',
        'enabled',
        'quiet_from',
        'quiet_to',
        'institutional_notices',
        'course_notices',
        'security_breaks_through',
        'weekly_digest',
    ];

    protected function casts(): array
    {
        return [
            'enabled' => 'boolean',
            'institutional_notices' => 'boolean',
            'course_notices' => 'boolean',
            'security_breaks_through' => 'boolean',
            'weekly_digest' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }
}
