<?php

namespace App\Services\Admin;

use App\Enums\RoleCode;
use App\Models\AuthSession;
use App\Models\RoleGrant;
use App\Models\Student;
use App\Models\StudentSession;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Reads the people desk needs on top of the account directory: the register totals
 * shown on each tab, the student records table and the role register.
 */
final class PeopleDeskReadModel
{
    private const STUDENT_ROWS = 25;

    /** @return array{accounts: int, students: int|null, roles: int} */
    public function tabCounts(bool $studentsVisible): array
    {
        return [
            'accounts' => User::query()->count(),
            'students' => $studentsVisible ? Student::query()->count() : null,
            'roles' => count(RoleCode::cases()),
        ];
    }

    /**
     * The student records the prototype lists on this desk, ordered the same way the
     * student directory orders them. Programme and level come from the learner's most
     * recent academic session.
     *
     * @return list<array<string, string|null>>
     */
    public function studentRecords(): array
    {
        $students = Student::query()
            ->orderBy('external_student_id')
            ->limit(self::STUDENT_ROWS)
            ->get(['id', 'matric_number', 'source_name', 'status']);
        $sessions = $this->latestSessions($students->pluck('id')->all());

        return $students->map(function (Student $student) use ($sessions): array {
            $current = $sessions->get($student->id);

            return [
                'id' => $student->id,
                'name' => (string) $student->source_name,
                'matric' => (string) $student->matric_number,
                'programme' => $current?->programme,
                'level' => $current?->level,
                'status' => $student->status?->value,
                'history_href' => route('students.history', $student, absolute: false),
            ];
        })->values()->all();
    }

    /**
     * One row per catalogue role. The holder count is read from the grants actually
     * stored; the MFA column mirrors ScopedAuthority::requiresMfa, the single rule the
     * session security middleware applies to a grant.
     *
     * @return list<array{code: string, scope: string, users: int, mfa: bool}>
     */
    public function roleRegister(): array
    {
        $holders = RoleGrant::query()
            ->join('roles', 'roles.id', '=', 'role_grants.role_id')
            ->groupBy('roles.code')
            ->selectRaw('roles.code as code, count(distinct role_grants.user_id) as holders')
            ->pluck('holders', 'code');

        return array_map(fn (RoleCode $role): array => [
            'code' => $role->value,
            'scope' => $role->scope()->value,
            'users' => (int) $holders->get($role->value, 0),
            'mfa' => self::requiresMfa($role),
        ], RoleCode::cases());
    }

    /**
     * Human elapsed time since each account was last seen on a device session.
     *
     * @param  list<string>  $accounts
     * @return array<string, string>
     */
    public function lastActive(array $accounts): array
    {
        if ($accounts === []) {
            return [];
        }

        return AuthSession::query()
            ->whereIn('user_id', $accounts)
            ->groupBy('user_id')
            ->selectRaw('user_id, max(last_seen) as last_seen')
            ->get()
            ->mapWithKeys(fn (AuthSession $row): array => [
                $row->user_id => $row->last_seen?->diffForHumans(['short' => true, 'parts' => 1]) ?? '',
            ])
            ->all();
    }

    public static function requiresMfa(RoleCode $role): bool
    {
        return ! in_array($role, [RoleCode::Student, RoleCode::Guardian], true);
    }

    /** @param  list<string>  $students @return Collection<string, object> */
    private function latestSessions(array $students): Collection
    {
        if ($students === []) {
            return collect();
        }

        return StudentSession::query()
            ->join('academic_sessions', 'academic_sessions.id', '=', 'student_sessions.session_id')
            ->join('programmes', 'programmes.id', '=', 'student_sessions.programme_id')
            ->join('academic_levels', 'academic_levels.id', '=', 'student_sessions.level_id')
            ->whereIn('student_sessions.student_id', $students)
            ->orderByDesc('academic_sessions.starts_on')
            ->orderBy('student_sessions.id')
            ->get(['student_sessions.student_id', 'programmes.name as programme', 'academic_levels.label as level'])
            ->groupBy('student_id')
            ->map(fn (Collection $group) => $group->first());
    }
}
