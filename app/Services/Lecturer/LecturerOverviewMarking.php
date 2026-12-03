<?php

namespace App\Services\Lecturer;

use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

final class LecturerOverviewMarking
{
    /**
     * @param  list<string>  $offeringIds
     * @return array{
     *     rows: list<array<string, mixed>>,
     *     awaiting: int,
     *     new: int
     * }
     */
    public function build(array $offeringIds): array
    {
        if ($offeringIds === []) {
            return ['rows' => [], 'awaiting' => 0, 'new' => 0];
        }

        $awaiting = $this->awaitingCount($offeringIds);
        $new = (clone $this->awaiting($offeringIds))
            ->where('v.submitted_at', '>=', now()->subDay())
            ->count();
        $versions = (clone $this->awaiting($offeringIds))
            ->select('v.id', 'v.submitted_at', 'a.due_at', 'i.title')
            ->orderBy('v.submitted_at')
            ->orderBy('v.id')
            ->limit(12)
            ->get();

        return [
            'rows' => $this->rows($versions),
            'awaiting' => $awaiting,
            'new' => (int) $new,
        ];
    }

    /** Latest submission versions with no score, counted without loading their rows. */
    public function awaitingCount(array $offeringIds): int
    {
        if ($offeringIds === []) {
            return 0;
        }

        return (int) (clone $this->awaiting($offeringIds))->count();
    }

    /** @param list<string> $offeringIds */
    private function awaiting(array $offeringIds): Builder
    {
        return DB::table('submissions as sub')
            ->join('assignments as a', 'a.id', '=', 'sub.assignment_id')
            ->join('assessment_items as i', 'i.id', '=', 'a.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->join('submission_versions as v', 'v.submission_id', '=', 'sub.id')
            ->whereIn('g.offering_id', $offeringIds)
            ->whereNotExists(fn (Builder $later): Builder => $later
                ->from('submission_versions as later')
                ->whereColumn('later.submission_id', 'sub.id')
                ->whereColumn('later.revision', '>', 'v.revision'))
            ->whereNotExists(fn (Builder $scored): Builder => $scored
                ->from('assessment_scores as sc')
                ->whereColumn('sc.submission_version_id', 'v.id'));
    }

    /**
     * @param  Collection<int, object>  $versions
     * @return list<array<string, mixed>>
     */
    private function rows($versions): array
    {
        $recipients = $versions->isEmpty()
            ? collect()
            : DB::table('submission_recipients as r')
                ->join('enrolments as e', 'e.id', '=', 'r.enrolment_id')
                ->join('students as st', 'st.id', '=', 'e.student_id')
                ->leftJoin('users as u', 'u.id', '=', 'st.user_id')
                ->whereIn('r.version_id', $versions->pluck('id'))
                ->select('r.version_id', 'u.full_name', 'st.source_name', 'st.matric_number')
                ->get()
                ->groupBy('version_id');

        return $versions->map(fn (object $version): array => [
            'id' => $version->id,
            'student' => $this->student($recipients->get($version->id)),
            'matric' => $recipients->get($version->id)?->first()?->matric_number,
            'assignment' => $version->title,
            'submitted' => Carbon::parse($version->submitted_at)->timezone(config('app.timezone'))->format('d M, H:i'),
            'late' => Carbon::parse($version->submitted_at)->gt(Carbon::parse($version->due_at)),
            'markHref' => null,
        ])->values()->all();
    }

    /** @param Collection<int, object>|null $recipients */
    private function student($recipients): string
    {
        $recipient = $recipients?->first();

        return $recipient?->full_name
            ?? $recipient?->source_name
            ?? $recipient?->matric_number
            ?? 'Student';
    }
}
