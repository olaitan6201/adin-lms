<?php

namespace App\Services\Student;

use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's exam hall: every paper on a published course they are Registered on, read back as their own
 * window, attempt count and next action. These are the numbers StartAttempt enforces, not a second opinion:
 * an accommodation override wins over the examination column, a fresh start is refused once the newest ordinal
 * reaches the cap and an unsubmitted attempt is resumed rather than redrawn. A row only states which control
 * the server would accept; no mark, question count, answer key, rubric or visibility record is read here.
 *
 * @phpstan-type RowShape array{id: string, title: string, course_code: string, opens_at: string, closes_at: string,
 *     attempts: array{max: int, left: int, ordinal: int|null}, state: string, state_label: string, tone: string,
 *     attempt_id: string|null, start_url: string|null, href: string|null}
 */
final class StudentExams
{
    /** Listing order: what to act on, then what is coming, then history. Each state's word and tone follow. */
    private const RANKS = ['in_progress' => 0, 'open' => 1, 'upcoming' => 2, 'submitted' => 3, 'closed' => 4];

    private const LABELS = ['in_progress' => 'In progress', 'open' => 'Open now', 'submitted' => 'Submitted', 'closed' => 'Closed'];

    private const TONES = ['in_progress' => 'sky', 'open' => 'amber', 'submitted' => 'emerald', 'upcoming' => 'slate', 'closed' => 'slate'];

    public function __construct(private readonly StudentOverviewCourses $courses) {}

    /** @return array{description: string, rows: list<RowShape>} The props, in the order the page contract declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $papers = $this->papers($scope['ids']);
        $exams = $papers->pluck('id')->all();
        $rules = $this->rules($exams, $scope['enrolments']);
        $attempts = $this->attempts($exams, $scope['enrolments']);
        $now = Carbon::now(config('app.timezone'))->toImmutable();
        $ordered = [];

        foreach ($papers as $paper) {
            $key = $paper->id.'|'.($scope['enrolments'][$paper->offering_id] ?? '');
            $ordered[] = $this->row($paper, $scope['codes'], $rules[$key] ?? [], $attempts[$key] ?? null, $now);
        }

        usort($ordered, fn (array $a, array $b): int => $a[0] === $b[0] ? $a[1] <=> $b[1] : $a[0] <=> $b[0]);
        $rows = array_column($ordered, 2);

        return ['description' => $this->description($rows), 'rows' => $rows];
    }

    /**
     * Papers on this learner's registered offerings; an enrolment is unique per offering, so none repeats.
     *
     * @param  list<string>  $offerings
     * @return Collection<int, object>
     */
    private function papers(array $offerings): Collection
    {
        if ($offerings === []) {
            return collect();
        }

        return DB::table('examinations as ex')
            ->join('assessment_items as i', 'i.id', '=', 'ex.item_id')
            ->join('gradebooks as b', 'b.id', '=', 'i.gradebook_id')
            ->whereIn('b.offering_id', $offerings)
            ->orderBy('ex.id')
            ->get(['ex.id', 'ex.opens_at', 'ex.closes_at', 'ex.max_attempts', 'b.offering_id', 'i.title']);
    }

    /**
     * This learner's approved overrides, keyed by the examination and the enrolment they were written against.
     *
     * @param  list<string>  $exams
     * @param  array<string, string>  $enrolments
     * @return array<string, array<string, mixed>>
     */
    private function rules(array $exams, array $enrolments): array
    {
        $wanted = array_values(array_filter($enrolments));

        if ($exams === [] || $wanted === []) {
            return [];
        }

        $found = DB::table('accommodations')->whereIn('exam_id', $exams)->whereIn('enrolment_id', $wanted)
            ->get(['exam_id', 'enrolment_id', 'overrides']);
        $map = [];

        foreach ($found as $record) {
            $map[$record->exam_id.'|'.$record->enrolment_id] = json_decode((string) $record->overrides, true) ?: [];
        }

        return $map;
    }

    /**
     * The newest attempt this learner holds on each paper, which is the row StartAttempt would resume.
     *
     * @param  list<string>  $exams
     * @param  array<string, string>  $enrolments
     * @return array<string, object>
     */
    private function attempts(array $exams, array $enrolments): array
    {
        $wanted = array_values(array_filter($enrolments));

        if ($exams === [] || $wanted === []) {
            return [];
        }

        $found = DB::table('examination_attempts')
            ->whereIn('exam_id', $exams)
            ->whereIn('enrolment_id', $wanted)
            ->orderByDesc('ordinal')
            ->get(['id', 'exam_id', 'enrolment_id', 'ordinal', 'submitted_at']);
        $newest = [];

        foreach ($found as $attempt) {
            $newest[$attempt->exam_id.'|'.$attempt->enrolment_id] ??= $attempt;
        }

        return $newest;
    }

    /**
     * One paper as this learner meets it, with the rank and instant the hall sorts the row by.
     *
     * @param  array<string, string>  $codes
     * @param  array<string, mixed>  $rules
     * @return array{0: int, 1: int, 2: RowShape}
     */
    private function row(object $paper, array $codes, array $rules, ?object $attempt, CarbonImmutable $now): array
    {
        $opens = $this->moment($rules['opens_at'] ?? $paper->opens_at);
        $closes = $this->moment($rules['closes_at'] ?? $paper->closes_at);
        $max = max(0, (int) ($rules['max_attempts'] ?? $paper->max_attempts));
        $used = $attempt === null ? 0 : (int) $attempt->ordinal;
        $state = match (true) {
            $attempt !== null && $attempt->submitted_at === null => 'in_progress',
            $now->lt($opens) => 'upcoming',
            $now->lt($closes) && $used < $max => 'open',
            $attempt !== null => 'submitted',
            default => 'closed',
        };
        $label = self::LABELS[$state] ?? 'Opens '.$opens->format('j M');

        return [
            self::RANKS[$state],
            ($state === 'upcoming' ? $opens : $closes)->getTimestamp(),
            [
                'id' => (string) $paper->id,
                'title' => (string) $paper->title,
                'course_code' => $codes[$paper->offering_id] ?? 'Course',
                'opens_at' => $opens->toIso8601String(),
                'closes_at' => $closes->toIso8601String(),
                'attempts' => ['max' => $max, 'left' => max(0, $max - $used), 'ordinal' => $attempt === null ? null : $used],
                'state' => $state,
                'state_label' => $label,
                'tone' => self::TONES[$state],
                'attempt_id' => $attempt === null ? null : (string) $attempt->id,
                'start_url' => $state === 'open' ? route('assessment.start', $paper->id, false) : null,
                'href' => $attempt === null ? null : route('assessment.paper', $attempt->id, false),
            ],
        ];
    }

    /**
     * What the hall is holding for this learner right now, in the same register voice as the other cards.
     *
     * @param  list<RowShape>  $rows
     */
    private function description(array $rows): string
    {
        if ($rows === []) {
            return 'No paper has been scheduled on the courses you are registered for yet.';
        }

        $count = count($rows);
        $courses = count(array_unique(array_column($rows, 'course_code')));
        $sitting = count(array_filter($rows, fn (array $row): bool => in_array($row['state'], ['in_progress', 'open'], true)));
        $waiting = $sitting === 0 ? 'nothing open right now' : Number::spell($sitting).' open now';

        return Str::ucfirst((string) Number::spell($count)).' '.Str::plural('paper', $count)
            .' across '.Number::spell($courses).' registered '.Str::plural('course', $courses).', '.$waiting.'.';
    }

    /** An instant read the way the learner surfaces read one: app timezone, no timezone lecture. */
    private function moment(mixed $at): CarbonImmutable
    {
        return Carbon::parse((string) $at)->timezone(config('app.timezone'))->toImmutable();
    }
}
