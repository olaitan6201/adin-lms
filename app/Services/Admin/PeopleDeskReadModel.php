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

    /**
     * Module entitlements summarised from RoleCatalogue::permissions; each label names the
     * platform areas the role's stored permission set operates on.
     *
     * @var array<string, string>
     */
    private const ROLE_MODULES = [
        RoleCode::SuperAdmin->value => 'People, academics, examinations, compliance, operations',
        RoleCode::InstitutionalAdmin->value => 'People, academics, portability',
        RoleCode::IctAdmin->value => 'Operations, security',
        RoleCode::Dean->value => 'People',
        RoleCode::HeadOfDepartment->value => 'People',
        RoleCode::Lecturer->value => 'People',
        RoleCode::Student->value => 'Learning',
        RoleCode::ExaminationOfficer->value => 'Examinations',
        RoleCode::QualityAssuranceOfficer->value => 'Compliance',
        RoleCode::Guardian->value => 'Progress',
        RoleCode::Registrar->value => 'Placements',
    ];

    public function __construct(private readonly StudentDeskStats $students) {}

    /** The student tab figures service, shared with the desk controller for the stat tiles. */
    public function studentStats(): StudentDeskStats
    {
        return $this->students;
    }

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
     * recent academic session; attendance is measured over the attendance desk window.
     * The table pages through the roster with the student_page query parameter.
     *
     * @return array{rows: list<array<string, string|int|null>>, previous: int|null, next: int|null}
     */
    public function studentRecords(): array
    {
        $students = Student::query()
            ->orderBy('external_student_id')
            ->simplePaginate(self::STUDENT_ROWS, ['id', 'user_id', 'matric_number', 'source_name', 'status'], 'student_page');
        $sessions = $this->latestSessions($students->pluck('id')->all());
        $standing = $this->students->attendancePercent($students->pluck('user_id')->filter()->values()->all());

        return [
            'rows' => $students->map(function (Student $student) use ($sessions, $standing): array {
                $current = $sessions->get($student->id);

                return [
                    'id' => $student->id,
                    'name' => $student->source_name ?? $student->matric_number,
                    'matric' => (string) $student->matric_number,
                    'programme' => $current?->programme,
                    'level' => $current?->level,
                    'attendance' => $student->user_id === null ? null : ($standing[$student->user_id] ?? null),
                    'status' => $student->status?->value,
                    'history_href' => route('students.history', $student, absolute: false),
                ];
            })->values()->all(),
            'previous' => $students->onFirstPage() ? null : $students->currentPage() - 1,
            'next' => $students->hasMorePages() ? $students->currentPage() + 1 : null,
        ];
    }

    /**
     * One row per catalogue role. The holder count is read from the grants actually
     * stored; the MFA column mirrors ScopedAuthority::requiresMfa, the single rule the
     * session security middleware applies to a grant.
     *
     * @return list<array{code: string, scope: string, users: int, modules: string, mfa: bool}>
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
            'modules' => self::ROLE_MODULES[$role->value],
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
