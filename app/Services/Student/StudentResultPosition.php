<?php

namespace App\Services\Student;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Where this learner ranks among the peers who share their programme.
 *
 * The population is the programme register (`student_sessions`), which is what the prototype's
 * "of N in programme" states; a learner with no register row falls back to the admission set their
 * accepted placement recorded. StudentResultStandings prices every one of them, and a peer whose
 * released results no scale can price is left out of the class rather than ranked on a part-figure.
 * The tile carries a position and a population count only — never a score, a course, or a rank band.
 *
 * @phpstan-type RecordShape array{
 *     grade: string, policy_id: string, credits: string|null,
 *     session_id: string|null, session: string|null, starts_on: string|null
 * }
 * @phpstan-type ScaleShape array{
 *     points: array<string, string>, span: string|null, pass: string|null,
 *     cohort: string|null, setLabel: string|null, gap: string|null
 * }
 */
final class StudentResultPosition
{
    private const DASH = '—';

    public function __construct(private readonly StudentResultStandings $standings) {}

    /**
     * @param  list<string>  $gradeIds
     * @param  array<string, RecordShape>  $records
     * @param  ScaleShape  $scale
     * @return array{label: string, value: string, hint: string}
     */
    public function build(User $learner, array $gradeIds, array $records, array $scale): array
    {
        $crowd = $this->crowd($learner, $scale);

        if ($crowd === null) {
            return $this->absent('No programme register lists you yet');
        }

        $ranks = $this->standings->forStudents($crowd['peers']);
        $mine = $ranks[$crowd['student']] ?? null;

        if ($mine === null) {
            return $this->absent($scale['gap'] ?? StudentResultPoints::GAP_PARTIAL);
        }

        $ahead = 0;
        foreach ($ranks as $student => $value) {
            if ($student !== $crowd['student'] && $value->compareTo($mine) > 0) {
                $ahead++;
            }
        }

        return [
            'label' => 'Class position',
            'value' => (string) ($ahead + 1),
            'hint' => 'of '.count($ranks).' with published results in '.Str::limit($crowd['label'], 32),
        ];
    }

    /**
     * @return array{label: string, value: string, hint: string}
     */
    private function absent(string $reason): array
    {
        return ['label' => 'Class position', 'value' => self::DASH, 'hint' => $reason];
    }

    /**
     * The learners this rank is measured against, named by the register that holds them.
     *
     * @param  ScaleShape  $scale
     * @return array{label: string, student: string, peers: list<string>}|null
     */
    private function crowd(User $learner, array $scale): ?array
    {
        $student = DB::table('students')->where('user_id', $learner->id)->value('id');

        if ($student === null) {
            return null;
        }

        $programme = $this->programme((string) $student);
        $peers = $programme === null
            ? ($scale['cohort'] === null ? [] : $this->placed((string) $scale['cohort']))
            : DB::table('student_sessions')->where('programme_id', $programme['id'])->pluck('student_id')->unique()->values()->all();

        if ($peers === []) {
            return null;
        }

        return [
            'label' => $programme === null ? 'your admission set' : $programme['label'],
            'student' => (string) $student,
            'peers' => $peers,
        ];
    }

    /**
     * The programme the learner's own academic register carries, from their newest session.
     *
     * @return array{id: string, label: string}|null
     */
    private function programme(string $student): ?array
    {
        $row = DB::table('student_sessions as ss')
            ->join('academic_sessions as s', 's.id', '=', 'ss.session_id')
            ->join('programmes as p', 'p.id', '=', 'ss.programme_id')
            ->where('ss.student_id', $student)
            ->orderByDesc('s.starts_on')
            ->orderByDesc('ss.session_id')
            ->first(['ss.programme_id', 'p.name as label']);

        return $row === null ? null : ['id' => (string) $row->programme_id, 'label' => (string) $row->label];
    }

    /**
     * The learners whose accepted placement puts them in the same admission set.
     *
     * @return list<string>
     */
    private function placed(string $cohort): array
    {
        return DB::table('placement_updates as pu')
            ->join('official_registrations as reg', 'reg.id', '=', 'pu.official_registration_id')
            ->join('placement_acceptances as pa', 'pa.placement_update_id', '=', 'pu.id')
            ->where('pu.entry_cohort_id', $cohort)
            ->pluck('reg.student_id')
            ->unique()
            ->values()
            ->all();
    }
}
