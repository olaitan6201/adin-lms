<?php

namespace App\Services\Student;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The newest announcements published to this learner: cohort-wide posts plus posts on their courses.
 */
final class StudentOverviewNotices
{
    private const SHOW = 3;

    /**
     * @param  array{ids: list<string>, codes: array<string, string>}  $courses
     * @return list<array<string, mixed>>
     */
    public function build(array $courses): array
    {
        return DB::table('announcements as n')
            ->where('n.published_at', '<=', Carbon::now())
            ->where(fn ($query) => $query->whereNull('n.offering_id')->orWhereIn('n.offering_id', $courses['ids']))
            ->orderByDesc('n.published_at')
            ->orderByDesc('n.id')
            ->limit(self::SHOW)
            ->get(['n.id', 'n.body', 'n.published_at', 'n.offering_id'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'title' => Str::limit($this->collapse((string) $row->body), 90),
                'meta' => $row->offering_id ? ($courses['codes'][$row->offering_id] ?? 'Course') : 'Institution',
                'time' => Carbon::parse($row->published_at)->timezone(config('app.timezone'))->diffForHumans(),
            ])
            ->all();
    }

    private function collapse(string $body): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
    }
}
