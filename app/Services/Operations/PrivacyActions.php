<?php

namespace App\Services\Operations;

use App\Enums\PrivacyCaseKind;
use App\Enums\PrivacyCaseStage;
use App\Enums\PrivacyOperation;
use App\Models\PrivacyApprovalReceipt;
use App\Models\PrivacyCaseFile;
use App\Models\PrivacyConsent;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * The work an approved privacy receipt authorises. Every entry point here runs inside the
 * transaction opened by {@see PrivacyCases::execute()} and only after the four-eyes guard passed.
 */
final class PrivacyActions
{
    public function __construct(private ConsentRegister $register) {}

    /** @return array<string,mixed> */
    public function run(PrivacyOperation $operation, User $subject, PrivacyApprovalReceipt $receipt): array
    {
        return match ($operation) {
            PrivacyOperation::Export => $this->exportAccount($subject),
            PrivacyOperation::RegistrationExtract => $this->registrationExtract($subject, $receipt),
            PrivacyOperation::Purge => $this->purgeExpiredConsents($subject, $receipt),
        };
    }

    /**
     * A registration extract is only ever approved against a case whose subject access was verified.
     * The approval records it and the extract re-checks it, because the case may have moved since.
     */
    public function requireVerifiedCase(User $subject, string $reference): void
    {
        $verified = PrivacyCaseFile::where('reference', $reference)->where('subject_id', $subject->id)
            ->where('kind', PrivacyCaseKind::Access)->where('stage', PrivacyCaseStage::Verified)->exists();
        abort_unless($verified, 409, 'A verified subject-access case is required.');
    }

    /** @return array<string,mixed> */
    private function exportAccount(User $subject): array
    {
        return [
            'account' => $subject->only(['id', 'full_name', 'email', 'status']),
            'consents' => PrivacyConsent::where('user_id', $subject->id)
                ->orderBy('granted_at')
                ->get(['purpose', 'notice_version', 'granted_at', 'withdrawn_at']),
        ];
    }

    /** @return array<string,mixed> */
    private function registrationExtract(User $subject, PrivacyApprovalReceipt $receipt): array
    {
        $this->requireVerifiedCase($subject, (string) $receipt->reference);

        return ['registrations' => DB::table('students')->join('enrolments', 'enrolments.student_id', '=', 'students.id')
            ->join('offerings', 'offerings.id', '=', 'enrolments.offering_id')
            ->where('students.user_id', $subject->id)->orderBy('enrolments.id')
            ->get(['students.external_student_id', 'offerings.external_offering_id', 'enrolments.status',
                'enrolments.enrolled_at', 'enrolments.completed_at'])];
    }

    /** @return array{deleted:int} */
    private function purgeExpiredConsents(User $subject, PrivacyApprovalReceipt $receipt): array
    {
        $hold = PrivacyCaseFile::where('subject_id', $subject->id)->where('kind', PrivacyCaseKind::Hold)
            ->where('stage', PrivacyCaseStage::Open)->lockForUpdate()->first();
        abort_if($hold !== null, 409, 'A retention hold prevents deletion.');
        $days = $this->register->days();
        abort_if($days === null || $days !== $receipt->retention_days, 409, 'Retention period changed. Renew approval.');

        $deleted = PrivacyConsent::where('user_id', $subject->id)
            ->where('purpose', ConsentRegister::PURPOSE)
            ->where('withdrawn_at', '<=', $receipt->recorded_at->subDays($days))
            ->delete();

        return ['deleted' => $deleted];
    }
}
