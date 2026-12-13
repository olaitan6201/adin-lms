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
            ->get(['n.id', 'n.title', 'n.body', 'n.published_at', 'n.offering_id'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'title' => $this->heading($row),
                'meta' => $row->offering_id ? ($courses['codes'][$row->offering_id] ?? 'Course') : 'Institution',
                'time' => Carbon::parse($row->published_at)->timezone(config('app.timezone'))->diffForHumans(),
            ])
            ->all();
    }

    /** A notice published without a heading still gets one line out of its own message. */
    private function heading(object $row): string
    {
        $title = $this->collapse((string) $row->title);

        return $title === '' ? Str::limit($this->collapse((string) $row->body), 90) : $title;
    }

    private function collapse(string $body): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', strip_tags($body)));
    }
}
