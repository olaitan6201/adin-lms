<?php

namespace App\Services\Student;

use App\Models\Examination;
use App\Models\User;
use App\Services\Assessment\SebConfig;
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
 * the server would accept; no mark, question count, answer key, rubric or breach tally is read here.
 *
 * The row also carries the examination-hall conditions `StartAttempt` will hold this candidate to, because the
 * rules and their penalty have to be on the page before the clock starts and not only on the paper after it.
 * The conditions are the sitting's own stored policy, normalised the same way the server enforces it — the
 * hall words them, it never invents them.
 *
 * @phpstan-type RowShape array{id: string, title: string, course_code: string, opens_at: string, closes_at: string,
 *     attempts: string, state: string, state_label: string, tone: string,
 *     start_url: string|null, href: string|null, acknowledge_url: string|null,
 *     hall: array<string, mixed>}
 */
final class StudentExams
{
    /** Listing order: what to act on, then what is coming, then history. Each state's word and tone follow. */
    private const RANKS = ['in_progress' => 0, 'open' => 1, 'upcoming' => 2, 'submitted' => 3, 'closed' => 4];

    private const LABELS = ['in_progress' => 'In progress', 'open' => 'Open now', 'submitted' => 'Submitted', 'closed' => 'Closed'];

    private const TONES = ['in_progress' => 'sky', 'open' => 'amber', 'submitted' => 'emerald', 'upcoming' => 'slate', 'closed' => 'slate'];

    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentExamAttempts $attemptStanding,
    ) {}

    /** @return array{description: string, rows: list<RowShape>} The props, in the order the page contract declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $papers = $this->papers($scope['ids']);
        $exams = $papers->pluck('id')->all();
        $rules = $this->rules($exams, $scope['enrolments']);
        $attempts = $this->attemptStanding->newest($exams, $scope['enrolments']);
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
            ->get(['ex.id', 'ex.opens_at', 'ex.closes_at', 'ex.max_attempts', 'ex.security_policy', 'b.offering_id', 'i.title']);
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
        $sittable = $state === 'open';

        return [
            self::RANKS[$state],
            ($state === 'upcoming' ? $opens : $closes)->getTimestamp(),
            [
                'id' => (string) $paper->id,
                'title' => (string) $paper->title,
                'course_code' => $codes[$paper->offering_id] ?? 'Course',
                'opens_at' => $opens->toIso8601String(),
                'closes_at' => $closes->toIso8601String(),
                'attempts' => $this->attemptStanding->sentence($state === 'in_progress', $max, $used),
                'state' => $state,
                'state_label' => $label,
                'tone' => self::TONES[$state],
                'start_url' => $sittable ? route('assessment.start', $paper->id, false) : null,
                'acknowledge_url' => $sittable ? route('assessment.acknowledge', $paper->id, false) : null,
                'hall' => $this->hall($paper),
                'href' => $attempt === null ? null : route('assessment.paper', $attempt->id, false),
            ],
        ];
    }

    /**
     * The conditions this sitting holds this candidate to, in the hall's own words.
     *
     * Normalised by the same reader the service enforces, so the rules accepted here are the rules the paper
     * applies. The names are the candidate's: the row says what the paper will and will not let them do.
     *
     * A SEB-only sitting also names the browser it must be sat in and hands over the file that launches it, so
     * the candidate can install and open it before the clock starts. The keys a permitted client presents never
     * appear here — a candidate holding one could answer the request hash from any browser.
     *
     * @return array<string, mixed>
     */
    private function hall(object $paper): array
    {
        $stored = $paper->security_policy ?? null;
        $decoded = is_string($stored) ? json_decode($stored, true) : $stored;
        $policy = Examination::readLockdown(is_array($decoded) ? $decoded : []);

        $hall = [
            'fullscreen' => $policy['require_fullscreen'],
            'tabs' => $policy['block_tab_switching'],
            'hidden' => $policy['observe_visibility'],
            'copy' => $policy['prevent_copy'],
            'print' => $policy['prevent_print'],
            'devtools' => $policy['block_devtools'],
            'camera' => $policy['record_snapshots'],
            'limit' => $policy['max_violations'],
            'auto_end' => $policy['auto_submit_on_breach'],
        ];

        // Absent rather than false: the card raises its SEB line from the presence of a browser to name.
        if ($policy['require_seb']) {
            $hall['seb'] = [
                'required' => true,
                'configUrl' => route('assessment.seb.config', $paper->id, false),
                'launchUrl' => SebConfig::launchUrl(route('assessment.seb.config', $paper->id, absolute: true)),
                'helpUrl' => SebConfig::HELP_URL,
            ];
        }

        return $hall;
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
