<?php

namespace App\Models;

use App\Enums\NotificationChannel;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationPreferenceChannel extends DomainModel
{
    protected $table = 'notification_preference_channels';

    protected $fillable = ['notification_preference_id', 'channel', 'enabled'];

    protected function casts(): array
    {
        return [
            'channel' => NotificationChannel::class,
            'enabled' => 'boolean',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function preference(): BelongsTo
    {
        return $this->belongsTo(NotificationPreference::class, 'notification_preference_id');
    }
}
