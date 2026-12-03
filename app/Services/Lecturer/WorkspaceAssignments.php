<?php

namespace App\Services\Lecturer;

use App\Enums\EnrolmentStatus;
use App\Models\Assignment;
use App\Models\Offering;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Assignment items for one offering with the number of learners who have submitted and the state
 * derived from the recorded window, linking to the real marking screen.
 */
final class WorkspaceAssignments
{
    /** @return list<array<string, mixed>> */
    public function rows(Offering $offering): array
    {
        $assignments = Assignment::query()
            ->join('assessment_items as i', 'i.id', '=', 'assignments.item_id')
            ->join('gradebooks as g', 'g.id', '=', 'i.gradebook_id')
            ->where('g.offering_id', $offering->id)
            ->orderBy('assignments.opens_at')
            ->get([
                'assignments.id',
                'assignments.opens_at',
                'assignments.due_at',
                'assignments.closes_at',
                'i.title',
            ]);

        $submitted = DB::table('submission_recipients as r')
            ->join('submission_versions as v', 'v.id', '=', 'r.version_id')
            ->join('submissions as s', 's.id', '=', 'v.submission_id')
            ->whereIn('s.assignment_id', $assignments->pluck('id'))
            ->groupBy('s.assignment_id')
            ->selectRaw('s.assignment_id, count(distinct r.enrolment_id) as total')
            ->pluck('total', 's.assignment_id');

        $learners = $offering->enrolments()->where('status', EnrolmentStatus::Registered->value)->count();

        return $assignments->map(function (Assignment $assignment) use ($submitted, $learners): array {
            $state = $this->state($assignment);

            return [
                'id' => $assignment->id,
                'title' => $assignment->title,
                'submitted' => (int) ($submitted[$assignment->id] ?? 0),
                'total' => $learners,
                'state' => $state,
                'stateLabel' => match ($state) {
                    'open' => 'Open',
                    'scheduled' => 'Scheduled',
                    default => 'Closed',
                },
                'due' => $assignment->due_at?->timezone(config('app.timezone'))->format('j M Y'),
                'href' => route('assignments.show', $assignment->id, false),
            ];
        })->all();
    }

    private function state(Assignment $assignment): string
    {
        $now = Carbon::now();

        if ($assignment->opens_at !== null && $now->lt($assignment->opens_at)) {
            return 'scheduled';
        }

        $closes = $assignment->closes_at ?? $assignment->due_at;

        return $closes !== null && $now->lte($closes) ? 'open' : 'closed';
    }
}
