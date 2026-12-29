<?php

namespace App\Services\Admin;

use App\Enums\PermissionCode;
use App\Enums\ReferenceKind;
use App\Http\Requests\Admin\AccountSearchRequest;
use App\Models\User;
use App\Services\Authority\RoleMatrix;
use App\Services\Authority\ScopedAuthority;
use App\Services\Identity\AccountDirectory;
use App\Services\Identity\InvitationDirectory;

/**
 * The people directory's own read: the register, the student table, the reference doors and the authority the
 * desk needs to draw each of them.
 *
 * Nothing here decides who may see what. The permissions are read from the same gates the routes and the
 * policies ask, so a desk that hides a control and a server that refuses the write cannot drift apart, and the
 * payload services stay responsible for the shape of the rows they already own.
 */
final class PeopleDeskPage
{
    public function __construct(
        private readonly AccountDirectory $directory,
        private readonly ScopedAuthority $authority,
        private readonly PeopleDeskReadModel $reads,
        private readonly AccountDirectoryPayloads $payloads,
        private readonly InvitationDirectory $invitations,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function read(AccountSearchRequest $request): array
    {
        $actor = $request->user();
        $search = $request->validated('q') ?? '';
        $facets = $request->facets();
        $accounts = $this->directory->search($search, $facets['status'], $facets['role'], $actor);
        $inspectRoles = $actor->can('viewAccess', User::class);
        $students = $this->authority->institutionAllows($actor, PermissionCode::RosterRead);
        $studentRecords = $students ? $this->reads->studentRecords() : ['rows' => [], 'page' => null];
        $trail = $this->trail($search, $facets);

        return [
            'accounts' => $this->payloads->accounts($accounts, $request, $inspectRoles),
            'invitations' => $this->invitations->pending($search),
            'q' => $search,
            'filters' => ['status' => $facets['status']?->value, 'role' => $facets['role']?->value],
            'pagination' => $this->payloads->pager($accounts, fn (int $number): string => $this->page($trail, 'page', $number)),
            'self' => $actor->id,
            'permissions' => [
                'provision' => $actor->can('create', User::class),
                'inspect_roles' => $inspectRoles,
                'change_status' => $actor->can('updateStatus', User::class),
                'students' => $students,
                'revoke_sessions' => $this->authority->institutionAllows($actor, PermissionCode::OperationsManage),
            ],
            'counts' => $this->reads->tabCounts($students),
            'student_records' => $studentRecords['rows'],
            'student_pagination' => $this->payloads->pager($studentRecords['page'], fn (int $number): string => $this->page($trail, 'student_page', $number)),
            'student_stats' => $students ? $this->reads->studentStats()->summary() : null,
            'role_matrix' => RoleMatrix::rows(),
            'role_register' => $this->reads->roleRegister(),
            'permission_codes' => array_map(
                fn (PermissionCode $code): string => $code->value,
                PermissionCode::cases(),
            ),
            'directory_href' => route('accounts.index', absolute: false),
            'export_href' => route('accounts.export', $trail, false),
            'invite_href' => route('accounts.invite', absolute: false),
            'reference_hrefs' => $this->referenceHrefs(),
            'students_href' => $students ? route('students.index', absolute: false) : null,
            'idle_minutes' => (int) config('session.lifetime'),
            'access' => $this->payloads->person($request, $request->validated('account'), $inspectRoles),
            'student_record' => $this->payloads->learner($request, $request->validated('student'), $students),
            'flash' => $request->session()->get('status'),
            'flash_focus' => $request->session()->get('focus'),
        ];
    }

    /**
     * The filters a page link carries forward, without the blanks.
     *
     * @param  array<string, mixed>  $facets
     * @return array<string, string>
     */
    private function trail(string $search, array $facets): array
    {
        return array_filter([
            'q' => $search,
            'status' => $facets['status']?->value,
            'role' => $facets['role']?->value,
        ], static fn (mixed $value): bool => $value !== '' && $value !== null);
    }

    private function page(array $trail, string $parameter, int $number): string
    {
        return route('accounts.index', $trail + [$parameter => $number], false);
    }

    /**
     * @return array<string, string>
     */
    private function referenceHrefs(): array
    {
        $kinds = ['faculty' => ReferenceKind::Faculty, 'department' => ReferenceKind::Department, 'offering' => ReferenceKind::Offering];

        return array_map(fn (ReferenceKind $kind): string => route('accounts.references', ['kind' => $kind->value], false), $kinds);
    }
}
