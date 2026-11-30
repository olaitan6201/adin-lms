<?php

namespace App\Services\Operations;

use App\Enums\OperationsEvent;
use App\Http\Resources\Operations\CaseFileResource;
use App\Models\AuditLog;
use App\Models\PrivacyCaseFile;
use Illuminate\Pagination\Paginator;

/**
 * Data-protection desk payload: the case register, the approval scopes and the server-owned
 * targets for every action. Identifier positions stay placeholders until a lookup value fills them.
 */
final class PrivacyDeskPage
{
    /** @return array<string, mixed> */
    public function read(): array
    {
        return [
            'csrf' => csrf_token(),
            'cases' => CaseFileResource::collection($this->cases()),
            'operations' => PrivacyOperationLabels::choices(),
            'routes' => self::routes(),
        ];
    }

    /** @return array<string, string> */
    public static function routes(): array
    {
        return [
            'cases' => route('operations.cases.store', absolute: false),
            'caseAdvance' => route('operations.cases.advance', ['case' => '__CASE__'], absolute: false),
            'incident' => route('operations.incident', absolute: false),
            'subjectOptions' => route('operations.privacy.subject-options', absolute: false),
            'approvals' => route('operations.approve', ['subject' => '__SUBJECT__'], absolute: false),
            'approvalOptions' => route('operations.privacy.approval-options', ['subject' => '__SUBJECT__'], absolute: false),
            'execute' => route('operations.execute', ['subject' => '__SUBJECT__', 'approval' => '__APPROVAL__'], absolute: false),
        ];
    }

    private function cases(): Paginator
    {
        $cases = PrivacyCaseFile::with('owner:id,full_name')
            ->orderByDesc('updated_at')
            ->orderByDesc('id')
            ->simplePaginate(15);
        $receipts = AuditLog::with('actor:id,full_name')
            ->whereIn('subject_key', $cases->getCollection()->map(fn (PrivacyCaseFile $case): string => AuditLog::subject($case)))
            ->where('action', OperationsEvent::CaseAdvanced->value)
            ->orderBy('occurred_at')->orderBy('id')
            ->get()->groupBy('subject_key');
        $cases->getCollection()->each(function (PrivacyCaseFile $case) use ($receipts): void {
            $case->setRelation('receipts', $receipts->get(AuditLog::subject($case), collect()));
        });

        return $cases;
    }
}
