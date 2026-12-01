<?php

namespace App\Services\Identity;

use App\Enums\AccountStatus;
use App\Enums\RoleCode;
use App\Models\AuditLog;
use App\Models\RoleGrant;
use App\Models\User;
use App\Services\Admin\PeopleDeskReadModel;
use App\Services\Lookups\OfferingLabels;
use Generator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Streams the account rows that match the desk's current search and records the export in
 * the audit ledger. It carries the same columns the desk shows and nothing beyond them.
 */
final class AccountDirectoryExport
{
    private const COLUMNS = ['Person', 'Email', 'Identifier', 'Roles', 'Unit', 'MFA', 'Last active', 'Status'];

    public function __construct(private readonly PeopleDeskReadModel $reads) {}

    /** @param Builder<User> $accounts */
    public function stream(User $actor, Builder $accounts, string $term, ?AccountStatus $status, ?RoleCode $role): StreamedResponse
    {
        $matched = $accounts->orderBy('email')
            ->with([
                'roleGrants.role',
                'roleGrants.accessScope.faculty:id,name',
                'roleGrants.accessScope.department:id,name',
                'roleGrants.accessScope.offering.curriculumCourse:id,course_id,title',
                'roleGrants.accessScope.offering.curriculumCourse.course:id,code',
                'roleGrants.accessScope.offering.semester:id,position,session_id',
                'roleGrants.accessScope.offering.semester.session:id,label',
            ])
            ->get();
        $elapsed = $this->reads->lastActive($matched->pluck('id')->all());
        AuditLog::forceCreate([
            'subject_key' => AuditLog::subject($actor),
            'occurred_at' => now(),
            'action' => 'directory.exported',
            'actor_id' => $actor->id,
            'details' => [
                'q' => $term,
                'status' => $status?->value,
                'role' => $role?->value,
                'rows' => $matched->count(),
                'source' => 'web',
            ],
        ]);

        return response()->streamDownload(function () use ($matched, $elapsed): void {
            $output = fopen('php://output', 'wb');

            if ($output === false) {
                throw new RuntimeException('Could not open the directory export stream.');
            }

            try {
                if (fputcsv($output, self::COLUMNS, escape: '') === false) {
                    throw new RuntimeException('Could not write the directory export.');
                }
                foreach ($this->rows($matched, $elapsed) as $row) {
                    if (fputcsv($output, $row, escape: '') === false) {
                        throw new RuntimeException('Could not write the directory export.');
                    }
                }
            } finally {
                fclose($output);
            }
        }, 'account-directory.csv', [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Cache-Control' => 'private, no_store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** @param Collection<int, User> $accounts @return Generator<int, list<string>> */
    private function rows(Collection $accounts, array $elapsed): Generator
    {
        foreach ($accounts as $account) {
            yield [
                $this->text($account->full_name),
                $this->text($account->email),
                $this->text($account->lecturer?->staff_number ?? $account->student?->matric_number ?? $account->email),
                $this->text($account->roleGrants->map(fn (RoleGrant $grant): string => $grant->role->code->value)->implode(', ')),
                $this->text($this->unit($account) ?? ''),
                $account->roleGrants->contains(fn (RoleGrant $grant): bool => PeopleDeskReadModel::requiresMfa($grant->role->code)) ? 'Yes' : 'No',
                $elapsed[$account->id] ?? 'Never signed in',
                $account->status->value,
            ];
        }
    }

    /** The faculty, department or offering the account's authority is anchored to, if it has one. */
    private function unit(User $account): ?string
    {
        foreach ($account->roleGrants as $grant) {
            $scope = $grant->accessScope;
            $named = $scope?->faculty?->name ?? $scope?->department?->name
                ?? ($scope?->offering !== null ? OfferingLabels::label($scope->offering) : null);

            if ($named !== null && $named !== '') {
                return $named;
            }
        }

        return $account->roleGrants->isNotEmpty() ? 'Institution-wide' : null;
    }

    /** Neutralise spreadsheet formula injection in any free-text column. */
    private function text(string $value): string
    {
        return preg_match('/\A(?:\s*[=+\-@]|[\t\r\n])/', $value) ? "'".$value : $value;
    }
}
