<?php

namespace App\Services\Operations;

use App\Enums\PrivacyOperation;

/**
 * Human wording for the privacy approval scopes, shared by the desk choices and the receipt options.
 */
final class PrivacyOperationLabels
{
    /** @var array<string, string> keyed by the persisted PrivacyOperation value */
    private const LABELS = [
        PrivacyOperation::Export->value => 'Export account and consent',
        PrivacyOperation::RegistrationExtract->value => 'Extract subject registrations for a verified access case',
        PrivacyOperation::Purge->value => 'Delete eligible withdrawn feedback consents',
    ];

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function choices(): array
    {
        return array_map(
            fn (PrivacyOperation $operation): array => [
                'value' => $operation->value,
                'label' => self::LABELS[$operation->value],
            ],
            PrivacyOperation::cases(),
        );
    }

    public static function label(PrivacyOperation $operation): string
    {
        return self::LABELS[$operation->value];
    }

    /**
     * Resolve a persisted operation value without trusting it to be a current scope.
     */
    public static function find(?string $operation): ?string
    {
        return $operation === null ? null : (self::LABELS[$operation] ?? null);
    }
}
