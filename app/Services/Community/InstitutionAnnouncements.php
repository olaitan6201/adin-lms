<?php

namespace App\Services\Community;

use App\Models\Announcement;
use App\Models\User;
use Illuminate\Support\Facades\DB;

final class InstitutionAnnouncements
{
    public function publish(User $author, string $body): Announcement
    {
        return DB::transaction(fn (): Announcement => Announcement::forceCreate([
            'offering_id' => null,
            'author_id' => $author->id,
            'body' => $body,
            'published_at' => now(),
        ]));
    }
}
