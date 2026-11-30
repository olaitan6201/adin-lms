<?php

namespace App\Services\Admin;

use App\Enums\NotificationChannel;
use App\Enums\PrivacyCaseStage;
use App\Models\GuardianAccess;
use App\Models\PrivacyCaseFile;
use App\Models\PrivacyConsent;
use App\Models\User;
use App\Services\Authority\ScopedAuthority;
use App\Services\Operations\ConsentRegister;
use App\Services\Operations\InfrastructureDesk;
use Illuminate\Http\UploadedFile;

/**
 * Read model for the administration desk. Every tab is composed from stores
 * that already exist: branding and monitoring through the operations services,
 * consent through the register, cases through the privacy ledger, sessions and
 * events through the auth ledger, and connection points through the
 * integrations configuration. No placeholder values are produced here.
 */
final class AdministrationDeskPage
{
    public function __construct(
        private SecurityDeskRows $security,
        private AuditTrailRows $audit,
        private IntegrationRegistry $integrations,
        private InfrastructureDesk $infrastructure,
        private ConsentRegister $consent,
        private ScopedAuthority $authority,
    ) {}

    /** @return array<string, mixed> */
    public function read(User $actor): array
    {
        return [
            'settings' => $this->settings($actor),
            'integrations' => [
                'connections' => $this->integrations->connections(),
                'portability' => $this->integrations->portability(),
            ],
            'security' => [
                'events' => $this->security->events(),
                'windowCount' => $this->security->windowCount(),
                'activeSessions' => $this->security->activeSessions(),
            ],
            'audit' => [
                'rows' => $this->audit->rows(),
                'total' => $this->audit->total(),
            ],
            'infrastructure' => $this->infrastructure->snapshot(),
            'backup' => [
                'statusFileConfigured' => is_string(config('operations.backup_status_file')) && config('operations.backup_status_file') !== '',
                'maxAgeHours' => $this->nullableInt(config('operations.backup_max_age_hours')),
            ],
            'privacy' => [
                'retentionDays' => $this->consent->days(),
                'totalCases' => PrivacyCaseFile::count(),
                'openCases' => PrivacyCaseFile::where('stage', '!=', PrivacyCaseStage::Closed->value)->count(),
            ],
            'routes' => $this->routes(),
        ];
    }

    /** @return array<string, mixed> */
    private function settings(User $actor): array
    {
        return [
            'systemName' => (string) config('app.name'),
            'idleMinutes' => (int) config('session.lifetime'),
            'uploadLimitBytes' => (int) UploadedFile::getMaxFilesize(),
            'mfaRequiredForOperator' => $this->authority->requiresMfa($actor),
            'consentNotice' => ConsentRegister::NOTICE,
            'consentPurpose' => ConsentRegister::PURPOSE,
            'consentGrants' => PrivacyConsent::whereNull('withdrawn_at')->count(),
            'consentWithdrawn' => PrivacyConsent::whereNotNull('withdrawn_at')->count(),
            'guardianApprovals' => GuardianAccess::whereNull('revoked_at')->count(),
            'deliveryChannels' => array_map(fn (NotificationChannel $case): string => $case->value, NotificationChannel::cases()),
        ];
    }

    /** @return array<string, string> */
    private function routes(): array
    {
        return [
            'auditExport' => route('admin.administration.audit.export', absolute: false),
            'sessions' => route('security.sessions', absolute: false),
            'privacyDesk' => route('operations.privacy', absolute: false),
            'consentDesk' => route('operations.consent.show', absolute: false),
            'exchangeDesk' => route('operations.courses', absolute: false),
            'operationsHome' => route('operations.index', absolute: false),
            'guardianApprovals' => route('guardian.permissions.index', absolute: false),
        ];
    }

    private function nullableInt(mixed $value): ?int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT);

        return $number === false ? null : $number;
    }
}
