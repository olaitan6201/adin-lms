<?php

namespace Tests\Feature\Insights;

use App\Enums\Assessment\AssessmentEvent;
use App\Enums\Assessment\ModerationStatus;
use App\Enums\Assessment\QuestionKind;
use App\Enums\EnrolmentStatus;
use App\Enums\OfferingAuditAction;
use App\Enums\OfferingStatus;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * The exam, approval and activity cards of the administration landing, rebuilt from the campus rows: which paper
 * is still open to whom, which decisions are waiting on the institution, and what the last day of recorded
 * activity says. The window rules are the ones the cards advertise — a closed paper is not upcoming, a marked
 * later revision is not pending, and an entry older than a day is not recent.
 */
trait AdminQueueQueries
{
    use AdminCardTotals;

    /**
     * The objective bank card. Without a session filter the card counts the whole institution, and with one it
     * counts only the questions whose bank belongs to a course delivered in that session.
     *
     * @return list<array{label: string, value: int}>
     */
    private function questionBank(?string $session): array
    {
        $counts = DB::table('question_versions as v')
            ->when($session !== null, fn (Builder $query): Builder => $query
                ->join('questions as q', 'q.id', '=', 'v.question_id')
                ->join('question_banks as b', 'b.id', '=', 'q.bank_id')
                ->whereIn('b.course_id', $this->sessionScope((string) $session)->reorder()->whereNotNull('c.id')->select('c.id')))
            ->whereNotExists(fn (Builder $query): Builder => $query->from('question_versions as later')
                ->whereColumn('later.question_id', '=', 'v.question_id')
                ->whereColumn('later.revision', '>', 'v.revision'))
            ->groupBy('v.kind')->selectRaw('v.kind, count(*) as total')->pluck('total', 'kind');
        $categories = ['Objective' => 0, 'Short answer' => 0, 'Essay' => 0, 'Other' => 0];

        foreach ($counts as $kind => $total) {
            $categories[$this->category(QuestionKind::tryFrom((string) $kind))] += (int) $total;
        }

        return collect($categories)->filter(fn (int $value): bool => $value > 0)
            ->map(fn (int $value, string $label): array => ['label' => $label, 'value' => $value])->values()->all();
    }

    /**
     * The upcoming papers beside the candidates each one is open to.
     *
     * @return list<array{id: string, title: string, meta: string, status: string}>
     */
    private function adminExams(string $session): array
    {
        return $this->sessionScope($session)->reorder()
            ->where('o.status', OfferingStatus::Published->value)
            ->join('gradebooks as b', 'b.offering_id', '=', 'o.id')
            ->join('assessment_items as i', 'i.gradebook_id', '=', 'b.id')
            ->join('examinations as ex', 'ex.item_id', '=', 'i.id')
            ->where('ex.closes_at', '>', now('UTC'))
            ->orderBy('ex.opens_at')->orderBy('ex.id')->limit(6)
            ->get(['ex.id', 'i.title', 'o.id as offering', 'o.external_offering_id', 'ex.opens_at', 'ex.closes_at'])
            ->map(fn (object $exam): array => $this->examRow($exam))->all();
    }

    /** @return list<array{id: string, title: string, status: string, level: string, requestedBy: string, waiting: string, href: string}> the card row as the landing prints it */
    private function adminQueue(?string $session): array
    {
        $rows = [];

        foreach ($this->pendingResults($session) as $grade) {
            $trail = $this->trail('grades', (string) $grade->id, AssessmentEvent::GradeCalculated->value);
            $rows[] = $this->queueRow('Result moderation', (string) $grade->external_offering_id,
                route('assessment.evidence', $grade->id, false), $trail);
        }

        foreach ($this->draftOfferings($session) as $draft) {
            $trail = $this->trail('offerings', (string) $draft->id, OfferingAuditAction::OfferingCreated->value);

            $rows[] = $this->queueRow('Draft offering', (string) ($draft->title ?? $draft->external_offering_id),
                route('academics.delivery', ['offering' => $draft->id], false).'#offering-'.$draft->id, $trail, $draft->created_at);
        }

        return array_slice($rows, 0, 12);
    }

    /** The sentence above the bank, which names how many papers the desk still counts as upcoming. */
    private function examSubtitle(int $upcoming): string
    {
        return match ($upcoming) {
            0 => 'Objective bank coverage across the question bank.',
            1 => 'Objective bank coverage for the upcoming examination.',
            2 => 'Objective bank coverage for the two upcoming examinations.',
            default => "Objective bank coverage for the {$upcoming} upcoming examinations.",
        };
    }

    /** @return list<array{id: string, who: string, action: string, when: string}> */
    private function adminActivity(): array
    {
        return DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.occurred_at', '>=', now('UTC')->subDay())
            ->orderByDesc('a.occurred_at')->orderBy('a.id')->limit(6)
            ->get(['a.id', 'a.action', 'a.details', 'a.occurred_at', 'u.full_name'])
            ->map(fn (object $row): array => [
                'id' => (string) $row->id,
                'who' => (string) ($row->full_name ?? 'System'),
                'action' => $this->recorded($row->details) ?? Str::headline(str_replace(['.', '_'], ' ', (string) $row->action)),
                'when' => Carbon::parse($row->occurred_at, 'UTC')->diffForHumans(['parts' => 1]),
            ])->all();
    }

    /** @return Collection<int, object> the newest unmarked revision of a released-but-withheld result */
    private function pendingResults(?string $session): Collection
    {
        return DB::table('grades as g')->join('enrolments as e', 'e.id', '=', 'g.enrolment_id')
            ->join('offerings as o', 'o.id', '=', 'e.offering_id')
            ->when($session !== null, fn (Builder $q): Builder => $q->whereIn('o.id', $this->sessionScope($session)->reorder()->select('o.id')))
            ->where('g.moderation_status', ModerationStatus::Pending->value)->whereNull('g.published_at')
            ->whereNotExists(fn (Builder $q): Builder => $q->from('grades as later')
                ->whereColumn('later.enrolment_id', '=', 'g.enrolment_id')->whereColumn('later.revision', '>', 'g.revision'))
            ->orderBy('g.id')->limit(12)->get(['g.id', 'g.revision', 'o.external_offering_id']);
    }

    /** @return Collection<int, object> the classes the delivery desk has not published yet */
    private function draftOfferings(?string $session): Collection
    {
        return DB::table('offerings as o')->leftJoin('curriculum_courses as c', 'c.id', '=', 'o.curriculum_course_id')
            ->when($session !== null, fn (Builder $q): Builder => $q->whereIn('o.id', $this->sessionScope($session)->reorder()->select('o.id')))
            ->where('o.status', OfferingStatus::Draft->value)->orderBy('o.external_offering_id')->limit(12)
            ->get(['o.id', 'o.external_offering_id', 'c.title', 'o.created_at']);
    }

    /** Who saved the row the queue waits on, the newest recorded entry for that subject winning. */
    private function trail(string $table, string $subject, string $action): ?object
    {
        return DB::table('audit_logs as a')->leftJoin('users as u', 'u.id', '=', 'a.actor_id')
            ->where('a.subject_key', "$table:$subject")->where('a.action', $action)
            ->orderBy('a.occurred_at')->get(['a.occurred_at', 'u.full_name as actor'])->last();
    }

    /** @param array{actor: string|null, at: string|null}|null $trail */
    private function queueRow(string $kind, string $title, string $href, ?object $trail, ?string $fallback = null): array
    {
        $at = $trail?->occurred_at ?? $fallback;
        $waiting = $at === null ? 'Not recorded' : str_replace(' ago', '', Carbon::parse($at, 'UTC')->diffForHumans(['parts' => 1]));

        return [
            'id' => $href, 'title' => $title, 'status' => $kind,
            'level' => $at !== null && Carbon::parse($at, 'UTC')->lt(now('UTC')->subDay()) ? 'high' : 'normal',
            'requestedBy' => (string) ($trail?->actor ?? 'Not recorded'),
            'waiting' => $waiting, 'href' => $href,
        ];
    }

    private function examRow(object $exam): array
    {
        $opens = Carbon::parse($exam->opens_at, 'UTC');
        $scheduled = now('UTC')->lt($opens);
        $timing = ($scheduled ? 'Opens ' : 'Closes ').($scheduled ? $opens : Carbon::parse($exam->closes_at, 'UTC'))->utc()->format('j M Y, H:i');
        $candidates = $this->cohortSize((string) $exam->offering);
        $meta = $exam->external_offering_id ? "{$exam->external_offering_id} · {$timing} · {$candidates} candidates" : "{$timing} · {$candidates} candidates";

        return ['id' => (string) $exam->id, 'title' => (string) $exam->title, 'meta' => $meta, 'status' => $scheduled ? 'Scheduled' : 'Open'];
    }

    private function cohortSize(string $offering): int
    {
        return DB::table('enrolments')->where('offering_id', $offering)
            ->where('status', EnrolmentStatus::Registered->value)->count();
    }

    private function category(?QuestionKind $kind): string
    {
        return match (true) {
            $kind?->isObjective() => 'Objective',
            $kind === QuestionKind::ShortAnswer => 'Short answer',
            $kind === QuestionKind::Essay => 'Essay',
            default => 'Other',
        };
    }

    private function recorded(?string $details): ?string
    {
        $decoded = $details === null ? null : json_decode($details, true);

        return is_array($decoded) && is_string($decoded['message'] ?? null) ? $decoded['message'] : null;
    }
}
