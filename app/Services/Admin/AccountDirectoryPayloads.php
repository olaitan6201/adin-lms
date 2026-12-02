<?php

namespace App\Services\Admin;

use App\Enums\RoleCode;
use App\Http\Resources\Admin\AccountAccessResource;
use App\Http\Resources\Admin\AccountSummaryResource;
use App\Models\Student;
use App\Models\User;
use App\Services\Identity\AccountAccess;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Contracts\Pagination\Paginator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

/**
 * The optional desk payloads the people directory loads on demand: the register rows,
 * the person drawer and the learner drawer. Each returns null or an empty shape when
 * the actor's permissions or the request parameters do not call for it.
 */
final class AccountDirectoryPayloads
{
    public function __construct(
        private readonly PeopleDeskReadModel $reads,
        private readonly AccountAccess $access,
    ) {}

    /**
     * The account register rows. Scope references are loaded here because the register shows
     * each account's unit, and lazy loading is prevented application-wide.
     *
     * @param  Paginator<User>  $accounts
     * @return list<array<string, mixed>>
     */
    public function accounts(Paginator $accounts, Request $request, bool $inspectRoles): array
    {
        $accounts->getCollection()
            ->loadMissing(
                'roleGrants.accessScope.faculty:id,name',
                'roleGrants.accessScope.department:id,name',
                'roleGrants.accessScope.offering.curriculumCourse:id,course_id,title',
                'roleGrants.accessScope.offering.curriculumCourse.course:id,code',
                'roleGrants.accessScope.offering.semester:id,position,session_id',
                'roleGrants.accessScope.offering.semester.session:id,label',
            );
        $elapsed = $this->reads->lastActive($accounts->getCollection()->pluck('id')->all());

        return array_map(
            fn (User $account): array => (new AccountSummaryResource($account))
                ->withRoles($inspectRoles)
                ->withLastActive($elapsed[$account->id] ?? null)
                ->resolve($request),
            $accounts->items(),
        );
    }

    /**
     * The window a register table's pager states: the record range the page holds, how many
     * matched the filters, and which page of how many. Links are built by the desk so each
     * table keeps its own query parameter. A table the actor may not read has no page at all.
     *
     * @param  callable(int): string  $href
     * @return array{previous: string|null, next: string|null, current: int, last: int, from: int|null, to: int|null, total: int}
     */
    public function pager(?LengthAwarePaginator $page, callable $href): array
    {
        if ($page === null) {
            return ['previous' => null, 'next' => null, 'current' => 1, 'last' => 1, 'from' => null, 'to' => null, 'total' => 0];
        }

        return [
            'previous' => $page->onFirstPage() ? null : $href($page->currentPage() - 1),
            'next' => $page->hasMorePages() ? $href($page->currentPage() + 1) : null,
            'current' => $page->currentPage(),
            'last' => $page->lastPage(),
            'from' => $page->firstItem(),
            'to' => $page->lastItem(),
            'total' => $page->total(),
        ];
    }

    /**
     * The person drawer payload, loaded only when the request names one account the
     * actor may inspect: never the setup super-admin accounts or the actor's own record.
     * The account's register-row summary rides along, so the drawer also opens from a
     * direct link to an account outside the loaded register page.
     */
    public function person(Request $request, ?string $accountId, bool $inspectRoles): ?array
    {
        if ($accountId === null || ! $inspectRoles) {
            return null;
        }

        $account = User::findOrFail($accountId);
        $setup = $account->id === $request->user()->id
            || $account->roleGrants()
                ->whereHas('role', fn ($query) => $query->where('code', RoleCode::SuperAdmin))
                ->exists();
        if ($setup) {
            return null;
        }

        $details = $this->access->details($request->user(), $account);
        $account->loadMissing(
            'lecturer:id,user_id,staff_number',
            'student:id,user_id,matric_number',
            'roleGrants.role:id,code',
            'roleGrants.accessScope.faculty:id,name',
            'roleGrants.accessScope.department:id,name',
            'roleGrants.accessScope.offering.curriculumCourse:id,course_id,title',
            'roleGrants.accessScope.offering.curriculumCourse.course:id,code',
            'roleGrants.accessScope.offering.semester:id,position,session_id',
            'roleGrants.accessScope.offering.semester.session:id,label',
        );
        $access = (new AccountAccessResource($details))->resolve($request);
        $access['summary'] = (new AccountSummaryResource($account))->withRoles()->resolve($request);

        return $access;
    }

    /**
     * The learner drawer payload, loaded when the request names one student the actor
     * may open under the same rule as the history screen.
     */
    public function learner(Request $request, ?string $studentId, bool $permitted): ?array
    {
        if ($studentId === null || ! $permitted) {
            return null;
        }

        $learner = Student::findOrFail($studentId);
        Gate::forUser($request->user())->authorize('viewHistory', $learner);

        return [
            'student' => [
                'id' => $learner->id,
                'matric_number' => $learner->matric_number,
                'source_name' => $learner->source_name ?? $learner->matric_number,
                'source_email' => $learner->source_email,
                'status' => $learner->status?->value,
                'history_href' => route('students.history', $learner, absolute: false),
            ],
            ...app(StudentRecordView::class)->read($learner),
        ];
    }
}
