<?php

namespace App\Models;

use App\Enums\NotificationCadence;
use App\Enums\NotificationCategory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NotificationPreference extends DomainModel
{
    protected $table = 'notification_preferences';

    protected $fillable = ['user_id', 'category', 'cadence'];

    protected function casts(): array
    {
        return [
            'category' => NotificationCategory::class,
            'cadence' => NotificationCadence::class,
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    /** @return HasMany<NotificationPreferenceChannel> */
    public function channels(): HasMany
    {
        return $this->hasMany(NotificationPreferenceChannel::class, 'notification_preference_id');
    }
}
